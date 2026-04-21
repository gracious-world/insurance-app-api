<?php
/**
 * 每日佣金-业绩结算程序 - 每天 00:10 执行
 * 
 * 功能：
 * 1. 结算每日利润
 * 2. 推荐人可享受被推荐人当日团队收益的10%，作为推荐奖励
 * 3. 被推荐人获得当日团队收益的90%
 * 
 * 业务规则：
 * - A（初学管理）推荐 B（初学管理）
 * - A 可获得 B 当日团队收益的 10%
 * - B 获得当日团队收益的 90%
 * 
 * 使用方法：
 * 在 crontab 中添加（每天 00:10 执行）：
 * 10 0 * * * /usr/bin/php /path/to/application/console/daily_profit_settle.php >> /path/to/logs/daily_profit_settle.log 2>&1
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

// 定义日志文件路径
$logDir = APP_PATH . '/logs';
if (!is_dir($logDir)) {
    // 如果 logs 目录不存在，尝试创建
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/daily_profit_settle.log';

// 记录开始时间
$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行每日佣金结算程序\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行每日佣金结算程序\n", FILE_APPEND | LOCK_EX);

try {
    // 计算昨天的日期范围（00:00:00 到 23:59:59）
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $yesterdayStart = $yesterday . ' 00:00:00';
    $yesterdayEnd = $yesterday . ' 23:59:59';
    $yesterdayStartTimestamp = strtotime($yesterdayStart);
    $yesterdayEndTimestamp = strtotime($yesterdayEnd);

    echo "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n", FILE_APPEND | LOCK_EX);

    // 查询昨天产生的担保服务费扣除记录（type=13, typename='担保服务费扣除'）
    $sql = "SELECT uid, username, SUM(amount) as total_amount 
            FROM caipiao_fuddetail 
            WHERE type = 13 and product_id >2 
            AND typename = '担保服务费扣除' 
            AND oddtime >= " . $yesterdayStartTimestamp . " 
            AND oddtime <= " . $yesterdayEndTimestamp . "
            GROUP BY uid, username";
    
    $result = $GLOBALS['db']->query($sql);
    if ($result === false) {
        throw new Exception('查询担保服务费扣除记录失败: ' . $GLOBALS['db']->error());
    }

    $premiumRecords = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $premiumRecords[] = $row;
    }

    if (empty($premiumRecords)) {
        echo "[" . date('Y-m-d H:i:s') . "] 昨天没有产生担保服务费扣除记录\n";
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 昨天没有产生担保服务费扣除记录\n", FILE_APPEND | LOCK_EX);
        exit(0);
    }

    echo "[" . date('Y-m-d H:i:s') . "] 找到 " . count($premiumRecords) . " 个用户的保费记录\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 找到 " . count($premiumRecords) . " 个用户的保费记录\n", FILE_APPEND | LOCK_EX);

    // 开始事务
    $GLOBALS['db']->startTransaction();

    $totalProcessed = 0;
    $totalSuccess = 0;
    $totalFailed = 0;

    foreach ($premiumRecords as $record) {
        $userId = intval($record['uid']);
        $username = $GLOBALS['db']->escape_string($record['username']);
        $totalPremium = floatval($record['total_amount']); // 总保费

        if ($totalPremium <= 0) {
            continue;
        }

        $totalProcessed++;

        try {
            // 获取用户信息（包括 parentid 和 edc_point）
            $userSql = "SELECT id, username, edc_point, parentid, proxy, isnb FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
            $userResult = $GLOBALS['db']->query($userSql);
            if ($userResult === false) {
                throw new Exception('查询用户失败');
            }
            $user = mysqli_fetch_assoc($userResult);
            if (!$user) {
                throw new Exception('用户不存在，用户ID: ' . $userId);
            }

            $currentEdcPoint = floatval(isset($user['edc_point']) ? $user['edc_point'] : 0);
            $parentId = intval($user['parentid']);

            // 计算收益分配
            $userProfit = $totalPremium * 0.9; // 用户本人获得 90%
            $parentProfit = $totalPremium * 0.1; // 直接上级获得 10%

            // 1. 给用户本人增加收益（90%）到 edc_point
            $newEdcPoint = $currentEdcPoint + $userProfit;
            $updateUserSql = "UPDATE caipiao_member SET edc_point = " . $newEdcPoint . " WHERE id = " . $userId;
            $updateResult = $GLOBALS['db']->query($updateUserSql);
            if (!$updateResult) {
                throw new Exception('更新用户EDC积分失败');
            }

            // 创建EDC积分记录：用户本人的团队收益（90%），type=3（团队返佣）
            $edcRecordData1 = array(
                'user_id' => $userId,
                'username' => $GLOBALS['db']->escape_string($username),
                'amount' => $userProfit,
                'type' => 3, // 3 团队返佣
                'create_time' => date('Y-m-d H:i:s')
            );

            $edcRecordId1 = $GLOBALS['db']->insert('edc_point_record', $edcRecordData1);
            if (!$edcRecordId1) {
                throw new Exception('创建用户EDC积分记录失败');
            }

            // 2. 如果有直接上级，给直接上级增加收益（10%）到 edc_point
            if ($parentId > 0) {
                // 获取直接上级信息（包括 edc_point）
                $parentSql = "SELECT id, username, edc_point, parentid, proxy, isnb FROM caipiao_member WHERE id = " . $parentId . " LIMIT 1 FOR UPDATE";
                $parentResult = $GLOBALS['db']->query($parentSql);
                if ($parentResult === false) {
                    throw new Exception('查询直接上级失败');
                }
                $parent = mysqli_fetch_assoc($parentResult);
                
                if ($parent) {
                    $parentCurrentEdcPoint = floatval(isset($parent['edc_point']) ? $parent['edc_point'] : 0);
                    $parentNewEdcPoint = $parentCurrentEdcPoint + $parentProfit;
                    $parentParentId = intval($parent['parentid']);

                    // 更新直接上级EDC积分
                    $updateParentSql = "UPDATE caipiao_member SET edc_point = " . $parentNewEdcPoint . " WHERE id = " . $parentId;
                    $updateParentResult = $GLOBALS['db']->query($updateParentSql);
                    if (!$updateParentResult) {
                        throw new Exception('更新直接上级EDC积分失败');
                    }

                    // 创建EDC积分记录：直接上级的推荐佣金（10%），type=1（推荐返佣）
                    $edcRecordData2 = array(
                        'user_id' => $parentId,
                        'username' => $GLOBALS['db']->escape_string($parent['username']),
                        'amount' => $parentProfit,
                        'type' => 1, // 1 推荐返佣
                        'create_time' => date('Y-m-d H:i:s')
                    );

                    $edcRecordId2 = $GLOBALS['db']->insert('edc_point_record', $edcRecordData2);
                    if (!$edcRecordId2) {
                        throw new Exception('创建直接上级EDC积分记录失败');
                    }

                    // 3. 如果直接上级也有上级，给直接上级的上级增加收益（直接上级收益的10%）到 edc_point
                    if ($parentParentId > 0) {
                        $grandParentProfit = $parentProfit * 0.1; // 直接上级收益的10%

                        // 获取直接上级的上级信息（包括 edc_point）
                        $grandParentSql = "SELECT id, username, edc_point, parentid, proxy, isnb FROM caipiao_member WHERE id = " . $parentParentId . " LIMIT 1 FOR UPDATE";
                        $grandParentResult = $GLOBALS['db']->query($grandParentSql);
                        if ($grandParentResult === false) {
                            throw new Exception('查询直接上级的上级失败');
                        }
                        $grandParent = mysqli_fetch_assoc($grandParentResult);
                        
                        if ($grandParent) {
                            $grandParentCurrentEdcPoint = floatval(isset($grandParent['edc_point']) ? $grandParent['edc_point'] : 0);
                            $grandParentNewEdcPoint = $grandParentCurrentEdcPoint + $grandParentProfit;

                            // 更新直接上级的上级EDC积分
                            $updateGrandParentSql = "UPDATE caipiao_member SET edc_point = " . $grandParentNewEdcPoint . " WHERE id = " . $parentParentId;
                            $updateGrandParentResult = $GLOBALS['db']->query($updateGrandParentSql);
                            if (!$updateGrandParentResult) {
                                throw new Exception('更新直接上级的上级EDC积分失败');
                            }

                            // 创建EDC积分记录：直接上级的上级的推荐佣金，type=1（推荐返佣）
                            $edcRecordData3 = array(
                                'user_id' => $parentParentId,
                                'username' => $GLOBALS['db']->escape_string($grandParent['username']),
                                'amount' => $grandParentProfit,
                                'type' => 1, // 1 推荐返佣
                                'create_time' => date('Y-m-d H:i:s')
                            );

                            $edcRecordId3 = $GLOBALS['db']->insert('edc_point_record', $edcRecordData3);
                            if (!$edcRecordId3) {
                                throw new Exception('创建直接上级的上级EDC积分记录失败');
                            }
                        }
                    }
                }
            }

            $totalSuccess++;
            echo "[" . date('Y-m-d H:i:s') . "] 用户 {$username} (ID: {$userId}) 结算成功，保费: {$totalPremium}，用户EDC积分收益: {$userProfit}，上级EDC积分收益: {$parentProfit}\n";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 用户 {$username} (ID: {$userId}) 结算成功，保费: {$totalPremium}，用户EDC积分收益: {$userProfit}，上级EDC积分收益: {$parentProfit}\n", FILE_APPEND | LOCK_EX);

        } catch (Exception $e) {
            $totalFailed++;
            $errorMsg = "用户 {$username} (ID: {$userId}) 结算失败: " . $e->getMessage();
            echo "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n", FILE_APPEND | LOCK_EX);
            // 继续处理下一个用户，不中断整个流程
        }
    }

    // 提交事务
    $GLOBALS['db']->commit();

    $endTime = date('Y-m-d H:i:s');
    $summary = "结算完成！总计: {$totalProcessed}，成功: {$totalSuccess}，失败: {$totalFailed}";
    echo "[" . $endTime . "] " . $summary . "\n";
    file_put_contents($logFile, "[" . $endTime . "] " . $summary . "\n", FILE_APPEND | LOCK_EX);

} catch (Exception $e) {
    // 回滚事务
    if (isset($GLOBALS['db'])) {
        $GLOBALS['db']->rollBack();
    }
    $errorMsg = "程序执行失败: " . $e->getMessage();
    echo "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n", FILE_APPEND | LOCK_EX);
    exit(1);
}

exit(0);
