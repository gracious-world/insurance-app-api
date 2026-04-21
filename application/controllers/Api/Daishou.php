<?php

defined('IN_PRJ') or die('No permission resources.');

// 显式导入 user 模型（使用 require_once 确保文件被加载）
if (!class_exists('user', false)) {
    require_once APP_PATH . '/application/models/user.php';
}
// 显式导入 Configs 模型（使用 require_once 确保文件被加载）
if (!class_exists('Configs', false)) {
    require_once APP_PATH . '/application/models/Configs.php';
}
// 支付服务类按需动态加载，不需要在这里预先导入

/**
 * 代收回调控制器
 * 处理第三方支付平台的回调通知
 * 路由：/api/daishou/{payCode}
 * 例如：/api/daishou/kdpay
 */
class Api_DaishouController extends BaseAppController
{
    public function init()
    {
        parent::init();
        // BaseAppController 已经处理了 JSON 响应和 CORS
    }

    /**
     * 记录支付回调日志到指定文件
     *
     * @param string $payCode 支付渠道代码，例如 kdpay、jdpay
     * @param string $message 日志内容
     */
    protected function logPayCallback($payCode, $message)
    {
        // 日志目录：/logs/pay
        $logDir = APP_PATH . '/logs/pay';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }

        // 日志文件：/logs/pay/{payCode}
        $logFile = $logDir . '/' . $payCode;

        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * KDPay 支付回调
     * 路由：/api/daishou/kdpay
     */
    public function kdpayAction()
    {
        try {
            // 接收 POST 参数（application/x-www-form-urlencoded 格式）
            $userCode = isset($_POST['userCode']) ? trim($_POST['userCode']) : '';
            $orderCode = isset($_POST['orderCode']) ? trim($_POST['orderCode']) : '';
            $amount = isset($_POST['amount']) ? trim($_POST['amount']) : '';
            $status = isset($_POST['status']) ? trim($_POST['status']) : '';
            $sign = isset($_POST['sign']) ? trim($_POST['sign']) : '';

            // 记录原始回调数据
            $this->logPayCallback('kdpay', '收到回调: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));

            // 参数验证
            if (empty($userCode) || empty($orderCode) || empty($amount) || empty($status) || empty($sign)) {
                $this->logPayCallback('kdpay', '回调参数不完整: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));
                echo 'error';
                return false;
            }

            // 根据 orderCode（trano）查找充值记录
            $recharge = $GLOBALS['db']->getRow("SELECT * FROM caipiao_recharge WHERE trano = '" . $GLOBALS['db']->escape_string($orderCode) . "' LIMIT 1");
            if (!$recharge) {
                $this->logPayCallback('kdpay', '未找到充值记录，订单号: ' . $orderCode);
                echo 'error';
                return false;
            }

            // 如果充值记录已经是成功状态（state=1），直接返回 success（防止重复处理）
            if ($recharge['state'] == 1) {
                $this->logPayCallback('kdpay', '充值记录已处理，订单号: ' . $orderCode);
                echo 'success';
                return false;
            }

            // 获取充值渠道信息，用于获取签名密钥
            $channel = $GLOBALS['db']->getRow("SELECT * FROM caipao_paychannel WHERE code = 'kdpay' AND status != 0 LIMIT 1");
            if (!$channel) {
                $this->logPayCallback('kdpay', '未找到充值渠道配置');
                echo 'error';
                return false;
            }

            $signKey = isset($channel['configs']) ? $channel['configs'] : '';
            if (empty($signKey)) {
                $this->logPayCallback('kdpay', '充值渠道签名密钥未配置');
                echo 'error';
                return false;
            }

            // 验证签名：MD5(orderCode&amount&userCode&status&key)，32位字母大写
            $signString = $orderCode . '&' . $amount . '&' . $userCode . '&' . $status . '&' . $signKey;
            $calculatedSign = strtoupper(md5($signString));

            if ($sign !== $calculatedSign) {
                $this->logPayCallback('kdpay', '签名验证失败，订单号: ' . $orderCode . ', 接收签名: ' . $sign . ', 计算签名: ' . $calculatedSign);
                echo 'error';
                return false;
            }

            // 验证商户号
            $channelMchId = isset($channel['account_number']) ? trim($channel['account_number']) : '';
            if ($userCode !== $channelMchId) {
                $this->logPayCallback('kdpay', '商户号不匹配，订单号: ' . $orderCode . ', 接收商户号: ' . $userCode . ', 配置商户号: ' . $channelMchId);
                echo 'error';
                return false;
            }

            // 验证金额（允许小数点误差）
            $rechargeAmount = floatval($recharge['amount']);
            $callbackAmount = floatval($amount);
            if (abs($rechargeAmount - $callbackAmount) > 0.01) {
                $this->logPayCallback('kdpay', '金额不匹配，订单号: ' . $orderCode . ', 充值金额: ' . $rechargeAmount . ', 回调金额: ' . $callbackAmount);
                echo 'error';
                return false;
            }

            // 如果 status == 3（已支付），处理充值成功
            if ($status == '3') {
                // 开始事务
                $GLOBALS['db']->startTransaction();

                try {
                    // 锁定用户记录
                    $userId = intval($recharge['uid']);
                    $lockSql = "SELECT id, username, balance, parentid, proxy, isnb FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
                    $lockResult = $GLOBALS['db']->query($lockSql);
                    if ($lockResult === false) {
                        throw new Exception('锁定用户行失败');
                    }
                    $lockedUser = mysqli_fetch_assoc($lockResult);

                    if (!$lockedUser) {
                        throw new Exception('用户不存在');
                    }

                    // 获取用户当前余额
                    $currentBalance = floatval(isset($lockedUser['balance']) ? $lockedUser['balance'] : 0);
                    $rechargeAmount = floatval($recharge['amount']);

                    // 增加用户余额
                    $newBalance = $currentBalance + $rechargeAmount;
                    $updateUserSql = "UPDATE caipiao_member SET balance = " . $newBalance . " WHERE id = " . $userId;
                    $updateUserResult = $GLOBALS['db']->query($updateUserSql);
                    if (!$updateUserResult) {
                        throw new Exception('更新用户余额失败');
                    }

                    // 创建账变记录
                    $trano = "J" . date("YmdHis") . rand(100, 999);
                    $fuddetailData = array(
                        'trano' => $trano,
                        'uid' => $userId,
                        'username' => $GLOBALS['db']->escape_string($lockedUser['username']),
                        'parentid' => intval(isset($lockedUser['parentid']) ? $lockedUser['parentid'] : 0),
                        'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                        'type' => intval($recharge['type']), // 使用充值记录的 type
                        'typename' => $GLOBALS['db']->escape_string($recharge['typename']),
                        'amount' => $rechargeAmount,
                        'amountbefor' => $currentBalance,
                        'amountafter' => $newBalance,
                        'dama' => 0.00,
                        'oddtime' => time(),
                        'remark' => 'KDPay支付回调：确认充值',
                        'change' => 1, // 1表示增加
                        'desc' => '',
                        'isnb' => intval(isset($lockedUser['isnb']) ? $lockedUser['isnb'] : 0),
                        'remark1' => isset($recharge['remark1']) ? $GLOBALS['db']->escape_string($recharge['remark1']) : '',
                        'remark2' => 'KDPay支付回调',
                        'is_recharge' => isset($recharge['is_recharge']) ? intval($recharge['is_recharge']) : 1,
                        'is_dama' => isset($recharge['is_dama']) ? intval($recharge['is_dama']) : 0,
                        'is_upgrade' => isset($recharge['is_upgrade']) ? intval($recharge['is_upgrade']) : 0,
                        'is_withdraw' => 0
                    );

                    $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
                    if (!$fuddetailId) {
                        throw new Exception('创建账变记录失败');
                    }

                    // 更新充值记录
                    $updateRechargeSql = "UPDATE caipiao_recharge SET 
                        state = 1, 
                        oldaccountmoney = " . $currentBalance . ", 
                        newaccountmoney = " . $newBalance . ",
                        stateadmin = 'KDPay回调'
                        WHERE id = " . intval($recharge['id']);
                    $updateRechargeResult = $GLOBALS['db']->query($updateRechargeSql);
                    if (!$updateRechargeResult) {
                        throw new Exception('更新充值记录失败');
                    }

                    // 提交事务
                    $GLOBALS['db']->commit();

                    $this->logPayCallback('kdpay', '回调处理成功，订单号: ' . $orderCode . ', 用户ID: ' . $userId . ', 充值金额: ' . $rechargeAmount);
                    echo 'success';
                    return false;

                } catch (Exception $e) {
                    // 回滚事务
                    $GLOBALS['db']->rollBack();
                    $this->logPayCallback('kdpay', '回调处理失败，订单号: ' . $orderCode . ', 错误: ' . $e->getMessage());
                    echo 'error';
                    return false;
                }
            } else {
                // status 不是 3（已支付），记录日志但不处理
                $this->logPayCallback('kdpay', '支付状态不是已支付，订单号: ' . $orderCode . ', 状态: ' . $status);
                echo 'success'; // 仍然返回 success，表示已收到回调
                return false;
            }

        } catch (Exception $e) {
            $this->logPayCallback('kdpay', '回调异常: ' . $e->getMessage());
            echo 'error';
            return false;
        }
    }

    /**
     * JDPay 支付回调
     * 路由：/api/daishou/jdpay
     */
    public function jdpayAction()
    {
        try {
            // 接收 POST 参数（application/x-www-form-urlencoded 格式）
            $userCode = isset($_POST['userCode']) ? trim($_POST['userCode']) : '';
            $orderCode = isset($_POST['orderCode']) ? trim($_POST['orderCode']) : '';
            $amount = isset($_POST['amount']) ? trim($_POST['amount']) : '';
            $status = isset($_POST['status']) ? trim($_POST['status']) : '';
            $sign = isset($_POST['sign']) ? trim($_POST['sign']) : '';

            // 记录原始回调数据
            $this->logPayCallback('jdpay', '收到回调: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));

            // 参数验证
            if (empty($userCode) || empty($orderCode) || empty($amount) || empty($status) || empty($sign)) {
                $this->logPayCallback('jdpay', '回调参数不完整: ' . json_encode($_POST, JSON_UNESCAPED_UNICODE));
                echo 'error';
                return false;
            }

            // 根据 orderCode（trano）查找充值记录
            $recharge = $GLOBALS['db']->getRow("SELECT * FROM caipiao_recharge WHERE trano = '" . $GLOBALS['db']->escape_string($orderCode) . "' LIMIT 1");
            if (!$recharge) {
                $this->logPayCallback('jdpay', '未找到充值记录，订单号: ' . $orderCode);
                echo 'error';
                return false;
            }

            // 如果充值记录已经是成功状态（state=1），直接返回 success（防止重复处理）
            if ($recharge['state'] == 1) {
                $this->logPayCallback('jdpay', '充值记录已处理，订单号: ' . $orderCode);
                echo 'success';
                return false;
            }

            // 获取充值渠道信息，用于获取签名密钥
            $channel = $GLOBALS['db']->getRow("SELECT * FROM caipao_paychannel WHERE code = 'jdpay' AND status != 0 LIMIT 1");
            if (!$channel) {
                $this->logPayCallback('jdpay', '未找到充值渠道配置');
                echo 'error';
                return false;
            }

            $signKey = isset($channel['configs']) ? $channel['configs'] : '';
            if (empty($signKey)) {
                $this->logPayCallback('jdpay', '充值渠道签名密钥未配置');
                echo 'error';
                return false;
            }

            // 验证签名：MD5(orderCode&amount&userCode&status&key)，32位字母大写
            $signString = $orderCode . '&' . $amount . '&' . $userCode . '&' . $status . '&' . $signKey;
            $calculatedSign = strtoupper(md5($signString));

            if ($sign !== $calculatedSign) {
                $this->logPayCallback('jdpay', '签名验证失败，订单号: ' . $orderCode . ', 接收签名: ' . $sign . ', 计算签名: ' . $calculatedSign);
                echo 'error';
                return false;
            }

            // 验证商户号
            $channelMchId = isset($channel['account_number']) ? trim($channel['account_number']) : '';
            if ($userCode !== $channelMchId) {
                $this->logPayCallback('jdpay', '商户号不匹配，订单号: ' . $orderCode . ', 接收商户号: ' . $userCode . ', 配置商户号: ' . $channelMchId);
                echo 'error';
                return false;
            }

            // 验证金额（允许小数点误差）
            $rechargeAmount = floatval($recharge['amount']);
            $callbackAmount = floatval($amount);
            if (abs($rechargeAmount - $callbackAmount) > 0.01) {
                $this->logPayCallback('jdpay', '金额不匹配，订单号: ' . $orderCode . ', 充值金额: ' . $rechargeAmount . ', 回调金额: ' . $callbackAmount);
                echo 'error';
                return false;
            }

            // 如果 status == 3（已支付），处理充值成功
            if ($status == '3') {
                // 开始事务
                $GLOBALS['db']->startTransaction();

                try {
                    // 锁定用户记录
                    $userId = intval($recharge['uid']);
                    $lockSql = "SELECT id, username, balance, parentid, proxy, isnb FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
                    $lockResult = $GLOBALS['db']->query($lockSql);
                    if ($lockResult === false) {
                        throw new Exception('锁定用户行失败');
                    }
                    $lockedUser = mysqli_fetch_assoc($lockResult);

                    if (!$lockedUser) {
                        throw new Exception('用户不存在');
                    }

                    // 获取用户当前余额
                    $currentBalance = floatval(isset($lockedUser['balance']) ? $lockedUser['balance'] : 0);
                    $rechargeAmount = floatval($recharge['amount']);

                    // 增加用户余额
                    $newBalance = $currentBalance + $rechargeAmount;
                    $updateUserSql = "UPDATE caipiao_member SET balance = " . $newBalance . " WHERE id = " . $userId;
                    $updateUserResult = $GLOBALS['db']->query($updateUserSql);
                    if (!$updateUserResult) {
                        throw new Exception('更新用户余额失败');
                    }

                    // 创建账变记录
                    $trano = "J" . date("YmdHis") . rand(100, 999);
                    $fuddetailData = array(
                        'trano' => $trano,
                        'uid' => $userId,
                        'username' => $GLOBALS['db']->escape_string($lockedUser['username']),
                        'parentid' => intval(isset($lockedUser['parentid']) ? $lockedUser['parentid'] : 0),
                        'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                        'type' => intval($recharge['type']), // 使用充值记录的 type
                        'typename' => $GLOBALS['db']->escape_string($recharge['typename']),
                        'amount' => $rechargeAmount,
                        'amountbefor' => $currentBalance,
                        'amountafter' => $newBalance,
                        'dama' => 0.00,
                        'oddtime' => time(),
                        'remark' => 'JDPay支付回调：确认充值',
                        'change' => 1, // 1表示增加
                        'desc' => '',
                        'isnb' => intval(isset($lockedUser['isnb']) ? $lockedUser['isnb'] : 0),
                        'remark1' => isset($recharge['remark1']) ? $GLOBALS['db']->escape_string($recharge['remark1']) : '',
                        'remark2' => 'JDPay支付回调',
                        'is_recharge' => isset($recharge['is_recharge']) ? intval($recharge['is_recharge']) : 1,
                        'is_dama' => isset($recharge['is_dama']) ? intval($recharge['is_dama']) : 0,
                        'is_upgrade' => isset($recharge['is_upgrade']) ? intval($recharge['is_upgrade']) : 0,
                        'is_withdraw' => 0
                    );

                    $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
                    if (!$fuddetailId) {
                        throw new Exception('创建账变记录失败');
                    }

                    // 更新充值记录
                    $updateRechargeSql = "UPDATE caipiao_recharge SET 
                        state = 1, 
                        oldaccountmoney = " . $currentBalance . ", 
                        newaccountmoney = " . $newBalance . ",
                        stateadmin = 'JDPay回调'
                        WHERE id = " . intval($recharge['id']);
                    $updateRechargeResult = $GLOBALS['db']->query($updateRechargeSql);
                    if (!$updateRechargeResult) {
                        throw new Exception('更新充值记录失败');
                    }

                    // 提交事务
                    $GLOBALS['db']->commit();

                    $this->logPayCallback('jdpay', '回调处理成功，订单号: ' . $orderCode . ', 用户ID: ' . $userId . ', 充值金额: ' . $rechargeAmount);
                    echo 'success';
                    return false;

                } catch (Exception $e) {
                    // 回滚事务
                    $GLOBALS['db']->rollBack();
                    $this->logPayCallback('jdpay', '回调处理失败，订单号: ' . $orderCode . ', 错误: ' . $e->getMessage());
                    echo 'error';
                    return false;
                }
            } else {
                // status 不是 3（已支付），记录日志但不处理
                $this->logPayCallback('jdpay', '支付状态不是已支付，订单号: ' . $orderCode . ', 状态: ' . $status);
                echo 'success'; // 仍然返回 success，表示已收到回调
                return false;
            }

        } catch (Exception $e) {
            $this->logPayCallback('jdpay', '回调异常: ' . $e->getMessage());
            echo 'error';
            return false;
        }
    }
}

