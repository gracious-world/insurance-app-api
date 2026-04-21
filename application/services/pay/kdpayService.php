<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * KDPay 支付对接服务
 */
class kdpayService
{
    /**
     * 支付网关地址
     */
    const PAY_API_URL = 'https://api.kdpayment.com/system/api/pay';
    
    /**
     * 支付查询网关地址
     */
    const QUERY_PAY_API_URL = 'https://api.kdpayment.com/system/api/query/pay-order';
    
    /**
     * 代付网关地址
     */
    const REMIT_API_URL = 'https://api.kdpayment.com/system/api/remit';
    
    /**
     * 代付查询网关地址
     */
    const QUERY_REMIT_API_URL = 'https://api.kdpayment.com/system/api/query/remit-order';
    
    /**
     * 创建支付订单
     * 
     * @param string $userCode 商户号
     * @param string $orderCode 商户订单号
     * @param float $amount 支付金额（以元为单位）
     * @param string $callbackUrl 回调地址
     * @param string $key 签名密钥
     * @return array 返回支付结果，包含 payUrl（支付链接）等信息
     * @throws Exception 当请求失败时抛出异常
     */
    public static function createOrder($userCode, $orderCode, $amount, $callbackUrl, $key)
    {
        // 参数验证
        if (empty($userCode) || empty($orderCode) || $amount <= 0 || empty($callbackUrl) || empty($key)) {
            throw new Exception('KDPay 支付参数不完整');
        }
        
        // 使用固定的支付网关地址
        $apiUrl = self::PAY_API_URL;

        // 支付类型：固定值3（K豆支付）
        $payType = '3';

        // 金额格式化为字符串（保留6位小数）
        $amountStr = number_format($amount, 6, '.', '');

        // 生成签名：MD5(orderCode&amount&payType&userCode&key)，32位字母大写
        $signString = $orderCode . '&' . $amountStr . '&' . $payType . '&' . $userCode . '&' . $key;
        $sign = strtoupper(md5($signString));

        // 准备请求参数
        $params = array(
            'userCode' => $userCode,
            'orderCode' => $orderCode,
            'amount' => $amountStr,
            'payType' => $payType,
            'callbackUrl' => $callbackUrl,
            'sign' => $sign
        );

        // 初始化 cURL
        $curl = curl_init();

        // 准备请求数据（application/x-www-form-urlencoded 格式）
        $postData = http_build_query($params);

        // 构建 HTTP 头
        $headers = array(
            'Content-Type: application/x-www-form-urlencoded'
        );

        // 设置 cURL 选项
        curl_setopt_array($curl, array(
            CURLOPT_URL => self::PAY_API_URL,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_HTTPHEADER => $headers,
        ));

        // 执行请求
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);

        // 关闭 cURL
        curl_close($curl);

        // 检查 cURL 错误
        if ($response === false || !empty($curlError)) {
            throw new Exception('KDPay 支付接口调用失败: ' . $curlError . ' (错误码: ' . $curlErrno . ')');
        }

        // 检查响应是否为空
        if (empty($response)) {
            throw new Exception('KDPay 支付接口返回空响应 (HTTP ' . $httpCode . ')');
        }

        // 解析响应（JSON 格式）
        $result = json_decode($response, true);

        // 检查 JSON 解析错误
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('KDPay 支付接口返回数据格式错误: ' . json_last_error_msg() . ' | 响应内容: ' . substr($response, 0, 200));
        }

        // 检查响应状态码
        if (!isset($result['code']) || $result['code'] != 200) {
            $errorMsg = isset($result['message']) ? $result['message'] : 'KDPay 支付接口返回错误';
            throw new Exception($errorMsg . ' (code: ' . (isset($result['code']) ? $result['code'] : 'unknown') . ')');
        }

        // 检查返回数据
        if (!isset($result['data']) || !isset($result['data']['url'])) {
            throw new Exception('KDPay 支付接口返回数据不完整');
        }

        // 返回支付结果
        return array(
            'success' => true,
            'payUrl' => $result['data']['url'],
            'orderNo' => isset($result['data']['orderNo']) ? $result['data']['orderNo'] : '',
            'payAmount' => isset($result['data']['payAmount']) ? $result['data']['payAmount'] : $amountStr,
            'rate' => isset($result['data']['rate']) ? $result['data']['rate'] : '1.0',
            'message' => isset($result['message']) ? $result['message'] : 'SUCCESS'
        );
    }
}
