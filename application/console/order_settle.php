<?php
/**
 * 订单结算程序 - 每日 00:06 执行
 * 
 * 功能分为两块：
 * 
 * 第一块：隔天自动结束订单
 * 1. 查找 orders 表中 status = 1（进行中）的订单
 * 2. 判断订单的 created_at 日期与当前日期不同（跨天了）
 * 3. 根据 auto_renewal 字段：
 *    - 如果 auto_renewal = 1（自动续费），将订单 status 更新为 0（未受保）
 *    - 如果 auto_renewal = 0（不续费），将订单 status 更新为 2（完成）
 * 4. 记录到订单变动表，info 为 '隔天自动结束订单'
 * 
 * 第二块：自动续保处理
 * 1. 第一块执行完成后，查找 status = 0（未受保）的订单
 * 2. 获取产品表的第5注金额（betting5 的第三段）
 * 3. 查询用户当前余额
 * 4. 如果余额足够：
 *    - 扣除用户余额
 *    - 记录到账变表（caipiao_fuddetail）
 *    - 记录到订单变动表，info 为 '自动续保扣除第5注保费'
 *    - 将订单 status 更新为 1（进行中）
 * 5. 如果余额不足：
 *    - 记录到订单变动表，info 为 '自动续保，金额不够扣除保费，续保失败'
 * 
 * 使用方法：
 * 在 crontab 中添加（每天 00:06 执行）：
 * 6 0 * * * /usr/bin/php /path/to/application/console/order_settle.php >> /path/to/logs/order_settle.log 2>&1
 */

// 定义常量
define('IN_PRJ', true);

// 获取项目根目录
$appPath = dirname(dirname(__DIR__));
define('APP_PATH', $appPath);

// 加载初始化文件（使用 Yaf 的初始化，可以复用配置和自动加载）
Yaf_Loader::import(APP_PATH . '/application/init.php');

// 创建 Yaf 应用实例（用于加载配置和 Bootstrap）
$app = new Yaf_Application(APP_PATH . "/conf/application.ini", 'develop');
$app->bootstrap(); // 执行 Bootstrap，初始化数据库等

// 确保数据库连接已初始化
if (!isset($GLOBALS['db'])) {
    $config = Yaf_Application::app()->getConfig();
    require_once APP_PATH . '/application/library/mysql.php';
    
    $dbConfig = [
        'host' => $config->database->config->m->host,
        'port' => isset($config->database->config->m->port) ? $config->database->config->m->port : '3306',
        'user' => $config->database->config->m->user,
        'pwd' => $config->database->config->m->pwd,
        'dbname' => $config->database->config->m->dbname
    ];
    
    $GLOBALS['db'] = new mysql($dbConfig);
}

// 初始化 Redis 连接（用于清理下注计数器）
if (!isset($GLOBALS['redis'])) {
    $config = Yaf_Application::app()->getConfig();
    $redis_server = $config->redis;
    if ($redis_server['isopen'] != 0) {
        $GLOBALS['redis'] = new Redis();
        $GLOBALS['redis']->connect($redis_server['host'], $redis_server['port']);
        if (isset($redis_server['pwd']) && $redis_server['pwd'] != '') {
            $GLOBALS['redis']->auth($redis_server['pwd']);
        }
        if (isset($redis_server['index'])) {
            $GLOBALS['redis']->select($redis_server['index']);
        }
    }
}

// 定义日志文件路径
$logDir = APP_PATH . '/logs';
if (!is_dir($logDir)) {
    // 如果 logs 目录不存在，尝试创建
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/order_settle.log';

// 记录开始时间
$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行订单结算程序\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行订单结算程序\n", FILE_APPEND | LOCK_EX);

try {
    // 获取当前日期（只取日期部分，不包含时间）
    $currentDate = date('Y-m-d');
    
    // ==========================================
    // 第一块：隔天自动结束订单（status = 1）
    // ==========================================
    echo "[" . date('Y-m-d H:i:s') . "] ========== 开始执行第一块：隔天自动结束订单 ==========\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] ========== 开始执行第一块：隔天自动结束订单 ==========\n", FILE_APPEND | LOCK_EX);
    
    $sql = "SELECT * FROM orders WHERE status = 1";
    $orders = $GLOBALS['db']->getAll($sql);
    
    $totalCount1 = count($orders);
    $settledCount1 = 0;
    $skippedCount1 = 0;
    $errorCount1 = 0;
    
    if ($totalCount1 > 0) {
        echo "[" . date('Y-m-d H:i:s') . "] 找到 {$totalCount1} 个进行中的订单，开始检查是否需要结算\n";
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 找到 {$totalCount1} 个进行中的订单，开始检查是否需要结算\n", FILE_APPEND | LOCK_EX);
        
        // 遍历每个订单
        foreach ($orders as $order) {
            try {
                $orderId = intval($order['id']);
                $orderNo = $order['orderno'];
                $userId = isset($order['user_id']) ? intval($order['user_id']) : 0;
                $username = $order['username'];
                $createdAt = $order['created_at'];
                
                // 获取订单创建日期（只取日期部分）
                $orderDate = date('Y-m-d', strtotime($createdAt));
                
                // 判断是否跨天：订单创建日期与当前日期不同
                if ($orderDate != $currentDate) {
                    // 跨天了，需要结束订单
                    // 根据 auto_renewal 字段决定订单状态
                    // auto_renewal = 1：自动续费，订单改为 0（未受保）
                    // auto_renewal = 0：不续费，订单改为 2（完成）
                    if ($order['auto_renewal'] == '1') {
                        $updateSql = "UPDATE orders SET remark1='自动结束昨天保单', status = 0 WHERE id = " . $orderId;
                    } else {
                        $updateSql = "UPDATE orders SET remark1='自动结束昨天保单，没有选择续保， 终结保单，请重新购买套餐', status = 2 WHERE id = " . $orderId;
                    }
                    
                    $updateResult = $GLOBALS['db']->query($updateSql);
                    
                    if ($updateResult) {
                        $settledCount1++;

                        // 隔天结束订单时，清掉该订单在 Redis 的下注计数器
                        // 参考 game_record.php：order_betting_number:{order_id}
                        $redisKey = 'order_betting_number:' . $orderId;
                        if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                            $GLOBALS['redis']->del($redisKey);
                            $redisMsg = "[" . date('Y-m-d H:i:s') . "] 已清理下注计数器 - 订单ID: {$orderId}, RedisKey: {$redisKey}\n";
                            echo $redisMsg;
                            file_put_contents($logFile, $redisMsg, FILE_APPEND | LOCK_EX);
                        }
                        
                        // 记录订单变动历史：隔天自动结束订单
                        if ($userId > 0) {
                            $historyData = array(
                                'order_id'  => $orderId,
                                'user_id'   => $userId,
                                'username'  => $GLOBALS['db']->escape_string($username),
                                'info'      => '隔天自动结束订单'
                            );
                            $GLOBALS['db']->insert('order_change_history', $historyData);
                        }
                        
                        $newStatus = ($order['auto_renewal'] == '1') ? '0（未受保）' : '2（完成）';
                        $msg = "[" . date('Y-m-d H:i:s') . "] 订单结算成功 - 订单ID: {$orderId}, 订单号: {$orderNo}, 用户名: {$username}, 创建日期: {$orderDate}, 当前日期: {$currentDate}, 新状态: {$newStatus}\n";
                        echo $msg;
                        file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    } else {
                        $errorCount1++;
                        $errorMsg = $GLOBALS['db']->error();
                        $msg = "[" . date('Y-m-d H:i:s') . "] 订单结算失败 - 订单ID: {$orderId}, 订单号: {$orderNo}, 错误: {$errorMsg}\n";
                        echo $msg;
                        file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    }
                } else {
                    // 同一天，不需要结算
                    $skippedCount1++;
                }
            } catch (Exception $e) {
                $errorCount1++;
                $msg = "[" . date('Y-m-d H:i:s') . "] 处理订单异常 - 订单ID: " . (isset($order['id']) ? $order['id'] : 'unknown') . ", 错误: " . $e->getMessage() . "\n";
                echo $msg;
                file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
            }
        }
    } else {
        echo "[" . date('Y-m-d H:i:s') . "] 没有找到进行中的订单\n";
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 没有找到进行中的订单\n", FILE_APPEND | LOCK_EX);
    }
    
    // 输出第一块统计信息
    $endTime1 = date('Y-m-d H:i:s');
    $summary1 = "[" . $endTime1 . "] 第一块完成 - 总计: {$totalCount1}, 已结算: {$settledCount1}, 跳过: {$skippedCount1}, 错误: {$errorCount1}\n";
    echo $summary1;
    file_put_contents($logFile, $summary1, FILE_APPEND | LOCK_EX);
    
    // 等待10秒，避免进程执行太快导致同时执行
    echo "[" . date('Y-m-d H:i:s') . "] 等待10秒后执行第二块...\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 等待10秒后执行第二块...\n", FILE_APPEND | LOCK_EX);
    sleep(10);
    
    // ==========================================
    // 第二块：自动续保处理（status = 0）
    // ==========================================
    echo "[" . date('Y-m-d H:i:s') . "] ========== 开始执行第二块：自动续保处理 ==========\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] ========== 开始执行第二块：自动续保处理 ==========\n", FILE_APPEND | LOCK_EX);
    
    $sql2 = "SELECT * FROM orders WHERE status = 0 and auto_renewal = 1" ;
    $orders2 = $GLOBALS['db']->getAll($sql2);
    
    $totalCount2 = count($orders2);
    $renewalSuccessCount = 0;
    $renewalFailedCount = 0;
    $errorCount2 = 0;
    
    if ($totalCount2 > 0) {
        echo "[" . date('Y-m-d H:i:s') . "] 找到 {$totalCount2} 个未受保的订单，开始检查是否需要续保\n";
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 找到 {$totalCount2} 个未受保的订单，开始检查是否需要续保\n", FILE_APPEND | LOCK_EX);
        
        // 遍历每个未受保的订单
        foreach ($orders2 as $order) {
            try {
                $orderId = intval($order['id']);
                $orderNo = $order['orderno'];
                $userId = isset($order['user_id']) ? intval($order['user_id']) : 0;
                $username = $order['username'];
                $productId = isset($order['product_id']) ? intval($order['product_id']) : 0;
                
                if ($userId <= 0 || $productId <= 0) {
                    $errorCount2++;
                    $msg = "[" . date('Y-m-d H:i:s') . "] 订单数据不完整，跳过续保 - 订单ID: {$orderId}, 订单号: {$orderNo}, user_id: {$userId}, product_id: {$productId}\n";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    continue;
                }
                
                // 获取产品信息，获取第5注金额
                $productSql = "SELECT id, product_title, betting5 FROM products WHERE id = " . $productId . " AND status = 1 LIMIT 1";
                $product = $GLOBALS['db']->getRow($productSql);
                
                if (!$product || empty($product['betting5'])) {
                    $errorCount2++;
                    $msg = "[" . date('Y-m-d H:i:s') . "] 产品不存在或 betting5 为空，跳过续保 - 订单ID: {$orderId}, 订单号: {$orderNo}, product_id: {$productId}\n";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    continue;
                }
                
                // 解析第5注金额（betting5 的第三段）
                $tmp5 = explode('|', $product['betting5']);
                $feeAmount = 0;
                if (isset($tmp5[2]) && is_numeric($tmp5[2])) {
                    $feeAmount = floatval($tmp5[2]);
                }
                
                if ($feeAmount <= 0) {
                    $errorCount2++;
                    $msg = "[" . date('Y-m-d H:i:s') . "] 第5注金额无效，跳过续保 - 订单ID: {$orderId}, 订单号: {$orderNo}, 金额: {$feeAmount}\n";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    continue;
                }
                
                // 开启事务，保证扣费 + 账变 + 状态变更的一致性
                $GLOBALS['db']->startTransaction();
                try {
                    // 锁定用户行
                    $lockSql = "SELECT id, username, balance, parentid, proxy FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
                    $lockResult = $GLOBALS['db']->query($lockSql);
                    if ($lockResult === false) {
                        throw new Exception('锁定用户行失败');
                    }
                    $lockedUser = mysqli_fetch_assoc($lockResult);
                    if (!$lockedUser) {
                        throw new Exception('用户不存在');
                    }
                    
                    $currentBalance = floatval($lockedUser['balance']);
                    
                    // 检查余额是否足够
                    if ($currentBalance < $feeAmount) {
                        // 余额不足，记录到订单变动表，然后提交事务（只保存变动记录，不扣费）
                        $historyData = array(
                            'order_id'  => $orderId,
                            'user_id'   => $userId,
                            'username'  => $GLOBALS['db']->escape_string($username),
                            'info'      => '自动续保，金额不够扣除保费，续保失败'
                        );
                        $GLOBALS['db']->insert('order_change_history', $historyData);
                        
                        // 提交事务（保存订单变动记录）
                        $GLOBALS['db']->commit();
                        
                        $renewalFailedCount++;
                        $msg = "[" . date('Y-m-d H:i:s') . "] 自动续保失败（余额不足） - 订单ID: {$orderId}, 订单号: {$orderNo}, 用户名: {$username}, 需要金额: {$feeAmount}, 当前余额: {$currentBalance}\n";
                        echo $msg;
                        file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    } else {
                        // 余额足够，进行续保扣费
                        // 生成账变单号
                        $trano = date('YmdHis') . $userId . rand(10000, 99999);
                        
                        $amountBefore = $currentBalance;
                        $amountAfter  = $currentBalance - $feeAmount;
                        
                        // 写入账变明细表
                        $fuddetailData = array(
                            'trano'       => $trano,
                            'uid'         => $userId,
                            'username'    => $GLOBALS['db']->escape_string($lockedUser['username']),
                            'parentid'    => isset($lockedUser['parentid']) ? intval($lockedUser['parentid']) : 0,
                            'proxy'       => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                            'type'        => 13, // 13 担保服务费扣除
                            'typename'    => '担保服务费扣除',
                            'amount'      => $feeAmount,
                            'amountbefor' => $amountBefore,
                            'amountafter' => $amountAfter,
                            'dama'        => 0.00,
                            'oddtime'     => time(),
                            'remark'      => '自动续保扣除保费',
                            'change'      => 2, // 2 支出
                            'desc'        => '自动续保扣除第5注保费，订单号：' . $orderNo,
                            'isnb'        => 0,
                            'remark1'     => '自动续保扣除保费',
                            'remark2'     => '',
                            'is_recharge' => 0,
                            'is_dama'     => 0,
                            'is_upgrade'  => 0,
                            'is_withdraw' => 0,
                            'order_id'    => $orderId,
                            'product_id'  => $product['id'],
                        );
                        
                        $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
                        if (!$fuddetailId) {
                            throw new Exception('创建续保账变记录失败');
                        }
                        
                        // 扣除用户余额（再次在 WHERE 条件中校验余额）
                        $updateUserSql = "UPDATE caipiao_member SET balance = balance - " . $feeAmount . " WHERE id = " . $userId . " AND balance >= " . $feeAmount;
                        $updateUserResult = $GLOBALS['db']->query($updateUserSql);
                        if (!$updateUserResult || $GLOBALS['db']->affected_rows() == 0) {
                            throw new Exception('更新用户余额失败，可能余额不足');
                        }
                        
                        // 将订单状态更新为 1（进行中）
                        $reopenSql = "UPDATE orders SET status = 1, remark1='自动续保成功', remark2 = '' WHERE id = " . $orderId . " LIMIT 1";
                        $reopenResult = $GLOBALS['db']->query($reopenSql);
                        if (!$reopenResult) {
                            throw new Exception('更新订单状态为进行中失败');
                        }
                        
                        // 记录到订单变动表：自动续保扣除第5注保费
                        $historyData2 = array(
                            'order_id'  => $orderId,
                            'user_id'   => $userId,
                            'username'  => $GLOBALS['db']->escape_string($username),
                            'info'      => '自动续保扣除第5注保费',
                            'type'      => 'order'
                        );
                        $GLOBALS['db']->insert('order_change_history', $historyData2);
                        
                        // 提交续保事务
                        $GLOBALS['db']->commit();
                        
                        $renewalSuccessCount++;
                        $msg = "[" . date('Y-m-d H:i:s') . "] 自动续保成功 - 订单ID: {$orderId}, 订单号: {$orderNo}, 用户名: {$username}, 扣除保费: {$feeAmount}, 扣费前余额: {$amountBefore}, 扣费后余额: {$amountAfter}\n";
                        echo $msg;
                        file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    }
                } catch (Exception $innerEx) {
                    // 续保过程中出现异常，回滚事务
                    $GLOBALS['db']->rollback();
                    $errorCount2++;
                    $errMsg = "[" . date('Y-m-d H:i:s') . "] 订单续保异常 - 订单ID: {$orderId}, 订单号: {$orderNo}, 错误: " . $innerEx->getMessage() . "\n";
                    echo $errMsg;
                    file_put_contents($logFile, $errMsg, FILE_APPEND | LOCK_EX);
                }
            } catch (Exception $e) {
                $errorCount2++;
                $msg = "[" . date('Y-m-d H:i:s') . "] 处理订单异常 - 订单ID: " . (isset($order['id']) ? $order['id'] : 'unknown') . ", 错误: " . $e->getMessage() . "\n";
                echo $msg;
                file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
            }
        }
    } else {
        echo "[" . date('Y-m-d H:i:s') . "] 没有找到未受保的订单\n";
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 没有找到未受保的订单\n", FILE_APPEND | LOCK_EX);
    }
    
    // 输出第二块统计信息
    $endTime2 = date('Y-m-d H:i:s');
    $summary2 = "[" . $endTime2 . "] 第二块完成 - 总计: {$totalCount2}, 续保成功: {$renewalSuccessCount}, 续保失败（余额不足）: {$renewalFailedCount}, 错误: {$errorCount2}\n";
    echo $summary2;
    file_put_contents($logFile, $summary2, FILE_APPEND | LOCK_EX);
    
    // 输出总体统计信息
    $endTime = date('Y-m-d H:i:s');
    $totalSummary = "[" . $endTime . "] ========== 订单结算程序全部完成 ==========\n";
    $totalSummary .= "[" . $endTime . "] 第一块统计 - 总计: {$totalCount1}, 已结算: {$settledCount1}, 跳过: {$skippedCount1}, 错误: {$errorCount1}\n";
    $totalSummary .= "[" . $endTime . "] 第二块统计 - 总计: {$totalCount2}, 续保成功: {$renewalSuccessCount}, 续保失败: {$renewalFailedCount}, 错误: {$errorCount2}\n";
    echo $totalSummary;
    file_put_contents($logFile, $totalSummary, FILE_APPEND | LOCK_EX);
    
} catch (Exception $e) {
    $errorMsg = "[" . date('Y-m-d H:i:s') . "] 执行订单结算程序出错: " . $e->getMessage() . "\n";
    echo $errorMsg;
    file_put_contents($logFile, $errorMsg, FILE_APPEND | LOCK_EX);
    exit(1);
}

exit(0);
