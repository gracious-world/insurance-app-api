<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 外部平台 API 服务类
 * 用于对接 https://m.hhmial.com/ 平台的 API
 */
class casinoService
{
    /**
     * 外部平台 API 基础 URL
     */
    const BASE_URL = 'https://m.hhmial.com/';

    /**
     * 通用 POST 请求方法
     * 
     * @param string $endpoint API 端点（例如：'api/users/invites'）
     * @param array $data 请求数据
     * @param array $options 额外的 cURL 选项（可包含 'authorization' 用于设置 Bearer token）
     * @return array 返回解析后的响应数据
     * @throws Exception 当请求失败时抛出异常
     */
    public static function post($endpoint, $data = [], $options = [])
    {
        // 构建完整的 URL
        $url = rtrim(self::BASE_URL, '/') . '/' . ltrim($endpoint, '/');

        // 初始化 cURL
        $curl = curl_init();

        // 准备请求数据（使用 URL 编码格式，如：page=1&limit=20）
        $postData = http_build_query($data);

        // 构建 HTTP 头（完全按照 Postman 代码）
        $headers = [
            'Content-Type: application/x-www-form-urlencoded'
        ];

        // 如果提供了 Authorization token，添加到头部
        if (isset($options['authorization']) && !empty($options['authorization'])) {
            $headers[] = 'Authorization: Bearer ' . $options['authorization'];
        }

        // 完全按照 Postman 生成的代码设置 cURL 选项
        curl_setopt_array($curl, array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0, // 无超时限制，和 Postman 一致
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
            throw new Exception('调用外部 API 失败: ' . $curlError . ' (错误码: ' . $curlErrno . ')');
        }
        
        // 检查响应是否为空
        if (empty($response)) {
            throw new Exception('外部 API 返回空响应 (HTTP ' . $httpCode . ')');
        }

        // 解析响应（API 返回 JSON 格式）
        $result = json_decode($response, true);

        // 检查 JSON 解析错误
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('外部 API 返回数据格式错误: ' . json_last_error_msg() . ' | 响应内容: ' . substr($response, 0, 200));
        }

        // 检查 HTTP 状态码
        if ($httpCode !== 200) {
            $errorMsg = isset($result['message']) ? $result['message'] : '外部 API 返回错误';
            throw new Exception('外部 API 错误 (HTTP ' . $httpCode . '): ' . $errorMsg);
        }

        return $result;
    }

    /**
     * 通用 POST 请求方法（JSON 格式）
     * 
     * @param string $endpoint API 端点（例如：'api/register'）
     * @param array $data 请求数据
     * @param array $options 额外的 cURL 选项（可包含 'authorization' 用于设置 Bearer token）
     * @return array 返回解析后的响应数据
     * @throws Exception 当请求失败时抛出异常
     */
    public static function postJson($endpoint, $data = [], $options = [])
    {
        // 构建完整的 URL
        $url = rtrim(self::BASE_URL, '/') . '/' . ltrim($endpoint, '/');

        // 初始化 cURL
        $curl = curl_init();

        // 准备请求数据（JSON 格式）
        $postData = json_encode($data);

        // 构建 HTTP 头
        $headers = [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($postData)
        ];

        // 如果提供了 Authorization token，添加到头部
        if (isset($options['authorization']) && !empty($options['authorization'])) {
            $headers[] = 'Authorization: Bearer ' . $options['authorization'];
        }

        // 设置 cURL 选项
        curl_setopt_array($curl, array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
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
            throw new Exception('调用外部 API 失败: ' . $curlError . ' (错误码: ' . $curlErrno . ')');
        }
        
        // 检查响应是否为空
        if (empty($response)) {
            throw new Exception('外部 API 返回空响应 (HTTP ' . $httpCode . ')');
        }

        // 解析响应（API 返回 JSON 格式）
        $result = json_decode($response, true);

        // 检查 JSON 解析错误
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('外部 API 返回数据格式错误: ' . json_last_error_msg() . ' | 响应内容: ' . substr($response, 0, 200));
        }

        // 检查 HTTP 状态码
        if ($httpCode !== 200) {
            $errorMsg = isset($result['message']) ? $result['message'] : '外部 API 返回错误';
            throw new Exception('外部 API 错误 (HTTP ' . $httpCode . '): ' . $errorMsg);
        }

        return $result;
    }

    /**
     * 用户注册
     * POST /api/register
     * 
     * 接口说明：
     * - 请求方式：HTTP POST
     * - 请求体：JSON 格式
     * - 响应：JSON 格式
     * 
     * @param string $name 用户名（登录账号）
     * @param string $realname 真实姓名
     * @param string $password 登录密码（≥ 8 位）
     * @param string $paypassword 支付密码（≥ 8 位）
     * @param string $inviteCode 邀请人的 6 位邀请码（必填）
     * @param string $authorization Bearer token（可选）
     * @return array 返回完整的响应数据（包含 code, message, data）
     * @throws Exception 当请求失败时抛出异常
     */
    public static function register($name, $realname, $password, $paypassword, $inviteCode, $authorization = '')
    {
        // 参数验证
        if (empty($name)) {
            throw new Exception('用户名不能为空');
        }
        if (empty($realname)) {
            throw new Exception('真实姓名不能为空');
        }
        if (empty($password)) {
            throw new Exception('登录密码不能为空');
        }
        if (strlen($password) < 8) {
            throw new Exception('登录密码长度不能少于8位');
        }
        if (empty($paypassword)) {
            throw new Exception('支付密码不能为空');
        }
        if (strlen($paypassword) < 8) {
            throw new Exception('支付密码长度不能少于8位');
        }
        if (empty($inviteCode)) {
            throw new Exception('邀请码不能为空');
        }

        // 构建请求参数（JSON 格式）
        $data = [
            'name' => $name,
            'realname' => $realname,
            'password' => $password,
            'paypassword' => $paypassword,
            'invite_code' => $inviteCode
        ];

        // 准备选项（如果提供了 Authorization token）
        $options = [];
        if (!empty($authorization)) {
            $options['authorization'] = $authorization;
        }

        // 调用 API（POST 请求，JSON 请求体，JSON 返回）
        $result = self::postJson('api/register', $data, $options);

        // 检查业务状态码
        // code = 200: 成功
        // code = 201: 用户名已存在
        // code = 202: 邀请码无效
        if (isset($result['code'])) {
            if ($result['code'] == 201) {
                throw new Exception('用户名已存在');
            }
            if ($result['code'] == 202) {
                $errorMsg = isset($result['message']) ? $result['message'] : '邀请码无效，请使用正确的邀请码注册';
                throw new Exception($errorMsg);
            }
            if ($result['code'] != 200) {
                $errorMsg = isset($result['message']) ? $result['message'] : '注册失败';
                throw new Exception($errorMsg);
            }
        }

        // 返回完整的 JSON 响应数据
        return $result;
    }

    /**
     * 获取所有用户及其邀请码列表
     * POST /api/users/invites
     * 
     * 接口说明：
     * - 请求方式：HTTP POST
     * - 请求体：application/x-www-form-urlencoded 格式
     * - 响应：JSON 格式
     * 
     * @param int $page 页码，默认 1
     * @param int $limit 每页条数，默认 50
     * @param string $authorization Bearer token（可选）
     * @return array 返回完整的响应数据（包含 code, message, data）
     * @throws Exception 当请求失败时抛出异常
     */
    public static function getUserInvites($page = 1, $limit = 50, $authorization = '')
    {
        // 构建请求参数
        $data = [
            'page' => (int)$page,
            'limit' => (int)$limit
        ];

        // 准备选项（如果提供了 Authorization token）
        $options = [];
        if (!empty($authorization)) {
            $options['authorization'] = $authorization;
        }

        // 调用 API（POST 请求，form-urlencoded 请求体，JSON 返回）
        $result = self::post('api/users/invites', $data, $options);

        // 检查业务状态码
        if (isset($result['code']) && $result['code'] != 200) {
            $errorMsg = isset($result['message']) ? $result['message'] : '获取用户邀请码列表失败';
            throw new Exception($errorMsg);
        }

        // 返回完整的 JSON 响应数据
        return $result;
    }

    /**
     * 生成签名（用于上下分接口）
     * 
     * @param array $params 请求参数（不包含 sgin 字段）
     * @param string $secret 密钥（zgp_secret）
     * @return string MD5 签名字符串
     */
    private static function generateSign($params, $secret)
    {
        // 去掉 sgin 字段（如果存在）
        unset($params['sgin']);
        
        // 按 key 升序排序
        ksort($params);
        
        // 拼接为 key1=value1&key2=value2&... 格式
        $signString = '';
        foreach ($params as $key => $value) {
            if ($signString !== '') {
                $signString .= '&';
            }
            $signString .= $key . '=' . $value;
        }
        
        // 在字符串末尾拼接密钥
        $signString .= $secret;
        
        // 对拼接后的完整字符串做 MD5
        return md5($signString);
    }

    /**
     * 上下分接口（仅本平台上下分）- 内部方法
     * POST /api/userblance
     * 
     * 接口说明：
     * - 请求方式：HTTP POST
     * - 请求体：JSON 格式
     * - 响应：JSON 格式
     * - 仅本地钱包和流水，不触发游戏API上下分
     * 
     * @param string $username 本平台用户名（必填）
     * @param string $merchantaccount 商户号（必填，需与系统配置一致）
     * @param string $gametype 平台/游戏类型标识（必填，用于记录到 transfer_logs.api_type）
     * @param string $serialNumber 订单号（必填，唯一）
     * @param float|string $amount 金额（必填）
     * @param int $action 操作方向：1=加钱（上分到本平台），2=扣钱（从本平台扣款）（必填）
     * @param int $type 业务类型，普通上下分建议传 1（必填）
     * @param string $zgpSecret 签名密钥 zgp_secret（可选，如果不提供则尝试从配置获取）
     * @return array 返回完整的响应数据（包含 code, message, data）
     * @throws Exception 当请求失败时抛出异常
     */
    private static function optBalance($username, $merchantaccount, $gametype, $serialNumber, $amount, $action, $type, $zgpSecret = '')
    {
        // 参数验证
        if (empty($username)) {
            throw new Exception('用户名不能为空');
        }
        if (empty($merchantaccount)) {
            throw new Exception('商户号不能为空');
        }
        if (empty($gametype)) {
            throw new Exception('平台/游戏类型标识不能为空');
        }
        if (empty($serialNumber)) {
            throw new Exception('订单号不能为空');
        }
        if (empty($amount) || floatval($amount) <= 0) {
            throw new Exception('金额必须大于0');
        }
        if (!in_array($action, [1, 2])) {
            throw new Exception('操作方向必须为 1（加钱）或 2（扣钱）');
        }
        if (empty($type)) {
            throw new Exception('业务类型不能为空');
        }

        // 获取签名密钥
        if (empty($zgpSecret)) {
            // 尝试从配置中获取
            if (class_exists('Configs') && isset($GLOBALS['configs'])) {
                $configs = $GLOBALS['configs'];
            } else {
                // 如果全局配置不存在，尝试直接获取
                if (class_exists('Configs')) {
                    $configs = Configs::getConfigs();
                } else {
                    $configs = [];
                }
            }
            
            if (isset($configs['zgp_secret'])) {
                $zgpSecret = $configs['zgp_secret'];
            } else {
                throw new Exception('签名密钥 zgp_secret 未配置');
            }
        }

        // 构建请求参数（不包含 sgin）
        $data = [
            'handle' => 'upuserblance',
            'username' => $username,
            'merchantaccount' => $merchantaccount,
            'gametype' => $gametype,
            'serialNumber' => $serialNumber,
            'amount' => $amount,
            'action' => intval($action),
            'type' => intval($type)
        ];

        // 生成签名
        $sign = self::generateSign($data, $zgpSecret);
        $data['sgin'] = $sign;

        // 调用 API（POST 请求，JSON 请求体，JSON 返回）
        $result = self::postJson('api/userblance', $data);

        // 检查业务状态码
        // code = 200: 成功
        // code = 1000: 商户号缺失
        // code = 202: 验签失败
        // code = 5008: 重复订单
        // code = 601: 余额不足（扣钱）
        if (isset($result['code'])) {
            if ($result['code'] == 1000) {
                throw new Exception('商户号缺失');
            }
            if ($result['code'] == 202) {
                throw new Exception('验证错误：验签失败');
            }
            if ($result['code'] == 5008) {
                throw new Exception('订单已经存在');
            }
            if ($result['code'] == 601) {
                throw new Exception('账户余额不足，无法完成');
            }
            if ($result['code'] != 200) {
                $errorMsg = isset($result['message']) ? $result['message'] : '上下分操作失败';
                throw new Exception($errorMsg);
            }
        }

        // 返回完整的 JSON 响应数据
        return $result;
    }

    /**
     * 加钱（上分到本平台）
     * POST /api/userblance
     * 
     * 接口说明：
     * - 请求方式：HTTP POST
     * - 请求体：JSON 格式
     * - 响应：JSON 格式
     * - 仅本地钱包和流水，不触发游戏API上下分
     * - 此方法固定 action = 1（加钱）
     * 
     * @param string $username 本平台用户名（必填）
     * @param string $merchantaccount 商户号（必填，需与系统配置一致）
     * @param string $gametype 平台/游戏类型标识（必填，用于记录到 transfer_logs.api_type）
     * @param string $serialNumber 订单号（必填，唯一）
     * @param float|string $amount 金额（必填）
     * @param int $type 业务类型，普通上下分建议传 1（必填，默认1）
     * @param string $zgpSecret 签名密钥 zgp_secret（可选，如果不提供则尝试从配置获取）
     * @return array 返回完整的响应数据（包含 code, message, data）
     * @throws Exception 当请求失败时抛出异常
     */
    public static function addMoney($username, $merchantaccount, $gametype, $serialNumber, $amount, $type = 1, $zgpSecret = '')
    {
        return self::optBalance($username, $merchantaccount, $gametype, $serialNumber, $amount, 1, $type, $zgpSecret);
    }

    /**
     * 扣钱（从本平台扣款）
     * POST /api/userblance
     * 
     * 接口说明：
     * - 请求方式：HTTP POST
     * - 请求体：JSON 格式
     * - 响应：JSON 格式
     * - 仅本地钱包和流水，不触发游戏API上下分
     * - 此方法固定 action = 2（扣钱）
     * 
     * @param string $username 本平台用户名（必填）
     * @param string $merchantaccount 商户号（必填，需与系统配置一致）
     * @param string $gametype 平台/游戏类型标识（必填，用于记录到 transfer_logs.api_type）
     * @param string $serialNumber 订单号（必填，唯一）
     * @param float|string $amount 金额（必填）
     * @param int $type 业务类型，普通上下分建议传 1（必填，默认1）
     * @param string $zgpSecret 签名密钥 zgp_secret（可选，如果不提供则尝试从配置获取）
     * @return array 返回完整的响应数据（包含 code, message, data）
     * @throws Exception 当请求失败时抛出异常（包括余额不足的情况）
     */
    public static function deductMoney($username, $merchantaccount, $gametype, $serialNumber, $amount, $type = 1, $zgpSecret = '')
    {
        return self::optBalance($username, $merchantaccount, $gametype, $serialNumber, $amount, 2, $type, $zgpSecret);
    }
}
