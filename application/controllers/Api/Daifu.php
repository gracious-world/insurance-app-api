<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 代付回调控制器
 * 处理第三方代付平台的回调通知
 * 路由：/api/daifu/{payCode}
 * 例如：/api/daifu/kdpay, /api/daifu/jdpay
 */
class Api_DaifuController extends BaseAppController
{
    public function init()
    {
        parent::init();
        // BaseAppController 已经处理了 JSON 响应和 CORS
    }

    /**
     * 记录代付回调日志到指定文件
     *
     * @param string $payCode 代付渠道代码，例如 kdpay、jdpay
     * @param string $message 日志内容
     */
    protected function logDaifuCallback($payCode, $message)
    {
        // 日志目录：/logs/daifu
        $logDir = APP_PATH . '/logs/daifu';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }

        // 日志文件：/logs/daifu/{payCode}
        $logFile = $logDir . '/' . $payCode;

        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * KDPay 代付回调
     * 路由：/api/daifu/kdpay
     */
    public function kdpayAction()
    {

        try {
            // 接收 POST 参数（application/x-www-form-urlencoded 格式）
            $orderCode = isset($_POST['orderCode']) ? trim($_POST['orderCode']) : '';
            $customerOrderCode = isset($_POST['customerOrderCode']) ? trim($_POST['customerOrderCode']) : '';
            $amount = isset($_POST['amount']) ? trim($_POST['amount']) : '';
            $userCode = isset($_POST['userCode']) ? trim($_POST['userCode']) : '';
            $status = isset($_POST['status']) ? trim($_POST['status']) : '';
            $remitTime = isset($_POST['remitTime']) ? trim($_POST['remitTime']) : '';
            $sign = isset($_POST['sign']) ? trim($_POST['sign']) : '';

            // 记录原始回调数据
            $this->logDaifuCallback('kdpay', '收到回调: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));

            // 参数验证
            if (empty($orderCode) || empty($customerOrderCode) || empty($amount) || 
                empty($userCode) || empty($status) || empty($sign)) {
                $this->logDaifuCallback('kdpay', '回调参数不完整: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));
                echo 'error';
                return false;
            }

            // 根据 customerOrderCode（trano）查找提现记录
            $withdraw = $GLOBALS['db']->getRow("SELECT * FROM caipiao_withdraw WHERE trano = '" . $GLOBALS['db']->escape_string($customerOrderCode) . "' LIMIT 1");
            if (!$withdraw) {
                $this->logDaifuCallback('kdpay', '未找到提现记录，订单号: ' . $customerOrderCode);
                echo 'error';
                return false;
            }

            // 获取代付渠道信息，用于获取签名密钥和商户号
            // 尝试从 caipiao_payset 表查找（Yii2 后台使用的表）
            $payset = $GLOBALS['db']->getRow("SELECT * FROM caipiao_payset WHERE code = 'kdpay' AND state = 1 LIMIT 1");
            if (!$payset) {
                // 如果找不到，尝试从 caipao_paychannel 表查找（兼容旧表）
                $payset = $GLOBALS['db']->getRow("SELECT * FROM caipao_paychannel WHERE code = 'kdpay' AND status != 0 LIMIT 1");
                if ($payset) {
                    $signKey = isset($payset['configs']) ? $payset['configs'] : '';
                    $mchId = isset($payset['mch_id']) ? $payset['mch_id'] : '';
                } else {
                    $this->logDaifuCallback('kdpay', '未找到代付渠道配置');
                    echo 'error';
                    return false;
                }
            } else {
                $signKey = isset($payset['sign_key']) ? $payset['sign_key'] : '';
                $mchId = isset($payset['mch_id']) ? $payset['mch_id'] : '';
            }

            if (empty($signKey)) {
                $this->logDaifuCallback('kdpay', '代付渠道签名密钥未配置');
                echo 'error';
                return false;
            }

            // 验证商户号
            if ($userCode != $mchId) {
                $this->logDaifuCallback('kdpay', '商户号不匹配，接收: ' . $userCode . ', 配置: ' . $mchId);
                echo 'error';
                return false;
            }

            // 验证签名：MD5(orderCode&customerOrderCode&amount&userCode&status&key)，32位字母大写
            $signString = $orderCode . '&' . $customerOrderCode . '&' . $amount . '&' . $userCode . '&' . $status . '&' . $signKey;
            $calculatedSign = strtoupper(md5($signString));

            $this->logDaifuCallback('kdpay', '签名验证: 接收=' . $sign . ', 计算=' . $calculatedSign);

            if ($sign !== $calculatedSign) {
                $this->logDaifuCallback('kdpay', '签名验证失败');
                echo 'error';
                return false;
            }

            // 验证金额（允许 0.01 的误差）
            $withdrawAmount = floatval($withdraw['amount']);
            $callbackAmount = floatval($amount);
            if (abs($withdrawAmount - $callbackAmount) > 0.01) {
                $this->logDaifuCallback('kdpay', '金额不匹配，提现记录: ' . $withdrawAmount . ', 回调: ' . $callbackAmount);
                echo 'error';
                return false;
            }

            // 状态映射：status=1(初始)→state=2(代付出款中), status=2(成功)→state=3(代付出款成功), status=3(失败)→state=4(代付出款失败)
            $stateMap = array(
                '1' => 2,  // 初始 → 代付出款中
                '2' => 3,  // 成功 → 代付出款成功
                '3' => 4,  // 失败 → 代付出款失败
            );

            if (!isset($stateMap[$status])) {
                $this->logDaifuCallback('kdpay', '无效的状态值: ' . $status);
                echo 'error';
                return false;
            }

            $newState = $stateMap[$status];

            // 如果已经是最终状态（成功或失败），不再更新（防止重复处理）
            if (in_array($withdraw['state'], array(3, 4))) {
                $this->logDaifuCallback('kdpay', '提现记录已是最终状态，订单号: ' . $customerOrderCode . ', 当前状态: ' . $withdraw['state']);
                echo 'success';
                return false;
            }

            // 更新提现记录状态
            $updateSql = "UPDATE caipiao_withdraw SET 
                state = " . intval($newState) . ",
                update_time = " . time() . ",
                stateadmin = 'KDPay回调'
                WHERE id = " . intval($withdraw['id']);
            
            $updateResult = $GLOBALS['db']->query($updateSql);
            if (!$updateResult) {
                $this->logDaifuCallback('kdpay', '更新提现记录失败，订单号: ' . $customerOrderCode);
                echo 'error';
                return false;
            }

            $this->logDaifuCallback('kdpay', '回调处理成功，订单号: ' . $customerOrderCode . ', 状态: ' . $status . ' → ' . $newState);
            echo 'success';
            return false;

        } catch (Exception $e) {
            $this->logDaifuCallback('kdpay', '回调异常: ' . $e->getMessage());
            echo 'error';
            return false;
        }
    }

    /**
     * JDPay 代付回调
     * 路由：/api/daifu/jdpay
     */
    public function jdpayAction()
    {
        try {
            // 接收 POST 参数（application/x-www-form-urlencoded 格式）
            $orderCode = isset($_POST['orderCode']) ? trim($_POST['orderCode']) : '';
            $customerOrderCode = isset($_POST['customerOrderCode']) ? trim($_POST['customerOrderCode']) : '';
            $amount = isset($_POST['amount']) ? trim($_POST['amount']) : '';
            $userCode = isset($_POST['userCode']) ? trim($_POST['userCode']) : '';
            $status = isset($_POST['status']) ? trim($_POST['status']) : '';
            $remitTime = isset($_POST['remitTime']) ? trim($_POST['remitTime']) : '';
            $sign = isset($_POST['sign']) ? trim($_POST['sign']) : '';

            // 记录原始回调数据
            $this->logDaifuCallback('jdpay', '收到回调: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));

            // IP 白名单校验（47.242.150.36）
            $ip = isset($_SERVER['HTTP_X_REAL_IP']) && $_SERVER['HTTP_X_REAL_IP']
                ? $_SERVER['HTTP_X_REAL_IP']
                : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

            if ($ip !== '47.242.150.36') {
                $this->logDaifuCallback('jdpay', '回调IP不在白名单: ' . $ip);
                echo 'error';
                return false;
            }

            // 参数验证
            if (empty($orderCode) || empty($customerOrderCode) || empty($amount) || 
                empty($userCode) || empty($status) || empty($sign)) {
                $this->logDaifuCallback('jdpay', '回调参数不完整: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));
                echo 'error';
                return false;
            }

            // 根据 customerOrderCode（trano）查找提现记录
            $withdraw = $GLOBALS['db']->getRow("SELECT * FROM caipiao_withdraw WHERE trano = '" . $GLOBALS['db']->escape_string($customerOrderCode) . "' LIMIT 1");
            if (!$withdraw) {
                $this->logDaifuCallback('jdpay', '未找到提现记录，订单号: ' . $customerOrderCode);
                echo 'error';
                return false;
            }

            // 获取代付渠道信息，用于获取签名密钥和商户号
            // 尝试从 caipiao_payset 表查找（Yii2 后台使用的表）
            $payset = $GLOBALS['db']->getRow("SELECT * FROM caipiao_payset WHERE code = 'jdpay' AND state = 1 LIMIT 1");
            if (!$payset) {
                // 如果找不到，尝试从 caipao_paychannel 表查找（兼容旧表）
                $payset = $GLOBALS['db']->getRow("SELECT * FROM caipao_paychannel WHERE code = 'jdpay' AND status != 0 LIMIT 1");
                if ($payset) {
                    $signKey = isset($payset['configs']) ? $payset['configs'] : '';
                    $mchId = isset($payset['mch_id']) ? $payset['mch_id'] : '';
                } else {
                    $this->logDaifuCallback('jdpay', '未找到代付渠道配置');
                    echo 'error';
                    return false;
                }
            } else {
                $signKey = isset($payset['sign_key']) ? $payset['sign_key'] : '';
                $mchId = isset($payset['mch_id']) ? $payset['mch_id'] : '';
            }

            if (empty($signKey)) {
                $this->logDaifuCallback('jdpay', '代付渠道签名密钥未配置');
                echo 'error';
                return false;
            }

            // 验证商户号
            if ($userCode != $mchId) {
                $this->logDaifuCallback('jdpay', '商户号不匹配，接收: ' . $userCode . ', 配置: ' . $mchId);
                echo 'error';
                return false;
            }

            // 验证签名：MD5(orderCode&customerOrderCode&amount&userCode&status&key)，32位字母大写
            $signString = $orderCode . '&' . $customerOrderCode . '&' . $amount . '&' . $userCode . '&' . $status . '&' . $signKey;
            $calculatedSign = strtoupper(md5($signString));

            $this->logDaifuCallback('jdpay', '签名验证: 接收=' . $sign . ', 计算=' . $calculatedSign);

            if ($sign !== $calculatedSign) {
                $this->logDaifuCallback('jdpay', '签名验证失败');
                echo 'error';
                return false;
            }

            // 验证金额（允许 0.01 的误差）
            $withdrawAmount = floatval($withdraw['amount']);
            $callbackAmount = floatval($amount);
            if (abs($withdrawAmount - $callbackAmount) > 0.01) {
                $this->logDaifuCallback('jdpay', '金额不匹配，提现记录: ' . $withdrawAmount . ', 回调: ' . $callbackAmount);
                echo 'error';
                return false;
            }

            // 状态映射：status=1(初始)→state=2(代付出款中), status=2(成功)→state=3(代付出款成功), status=3(失败)→state=4(代付出款失败)
            $stateMap = array(
                '1' => 2,  // 初始 → 代付出款中
                '2' => 3,  // 成功 → 代付出款成功
                '3' => 4,  // 失败 → 代付出款失败
            );

            if (!isset($stateMap[$status])) {
                $this->logDaifuCallback('jdpay', '无效的状态值: ' . $status);
                echo 'error';
                return false;
            }

            $newState = $stateMap[$status];

            // 如果已经是最终状态（成功或失败），不再更新（防止重复处理）
            if (in_array($withdraw['state'], array(3, 4))) {
                $this->logDaifuCallback('jdpay', '提现记录已是最终状态，订单号: ' . $customerOrderCode . ', 当前状态: ' . $withdraw['state']);
                echo 'success';
                return false;
            }

            // 更新提现记录状态
            $updateSql = "UPDATE caipiao_withdraw SET 
                state = " . intval($newState) . ",
                update_time = " . time() . ",
                stateadmin = 'JDPay回调'
                WHERE id = " . intval($withdraw['id']);
            
            $updateResult = $GLOBALS['db']->query($updateSql);
            if (!$updateResult) {
                $this->logDaifuCallback('jdpay', '更新提现记录失败，订单号: ' . $customerOrderCode);
                echo 'error';
                return false;
            }

            $this->logDaifuCallback('jdpay', '回调处理成功，订单号: ' . $customerOrderCode . ', 状态: ' . $status . ' → ' . $newState);
            echo 'success';
            return false;

        } catch (Exception $e) {
            $this->logDaifuCallback('jdpay', '回调异常: ' . $e->getMessage());
            echo 'error';
            return false;
        }
    }
}
