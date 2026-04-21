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

// 定义日志文件路径：logs/daily_profit_settle/YYYY-MM-DD.log
$logDir = APP_PATH . '/logs/daily_profit_settle';
if (!is_dir($logDir)) {
    // 如果日志目录不存在，尝试创建
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/' . date('Y-m-d') . '.log';

 
// 记录开始时间
$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行每日佣金结算程序\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行每日佣金结算程序\n", FILE_APPEND | LOCK_EX);

try {
    // 计算昨天的日期范围（00:00:00 到 23:59:59）
    $yesterday =  '2026-03-27'   ;// date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day')); // date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day'));
    $yesterdayStart = $yesterday . ' 00:00:00';
    $yesterdayEnd = $yesterday . ' 23:59:59';
    
    
    
    
    $yesterdayStartTimestamp = strtotime($yesterdayStart);
    $yesterdayEndTimestamp = strtotime($yesterdayEnd);

    echo "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n", FILE_APPEND | LOCK_EX);

    // 查询昨天产生的担保服务费扣除记录（type=13, typename='担保服务费扣除'）
    $sql = "SELECT m.parentid,m.parent_tree,m.pro_id,m.pro_title,  f.uid, m.username, f.order_id, f.product_id, SUM(f.amount) as total_amount,f.have_need_return
            FROM caipiao_fuddetail  as f left join caipiao_member as m on f.uid = m.id
            WHERE f.type = 13  
            AND f.typename = '担保服务费扣除' 
            AND f.oddtime >= " . $yesterdayStartTimestamp . " 
            AND f.oddtime <= " . $yesterdayEndTimestamp . "
            AND f.order_id > 0
            GROUP BY f.uid, m.username, f.order_id, f.product_id";
  echo $sql ; die(" -");
  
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
  

    // 按级别确定比例   职位ID和比例   只有直属才有 
    $levelRate = [
        7 => 0.90,
        6 => 0.70,
        5 => 0.60,
        4 => 0.50,
        3 => 0.40,
    ];
    //这里是 主要处理程序 
/* 类似这结构
Array
(
    [0] => Array
        (
            [parentid] => 21
            [parent_tree] => ,18,19,21
            [uid] => 22
            [username] => z00005
            [order_id] => 4
            [product_id] => 7
            [total_amount] => 6400.00
        )

    [1] => Array
        (
            [parentid] => 22
            [parent_tree] => ,18,19,21,22
            [uid] => 23
            [username] => z00006
            [order_id] => 5
            [product_id] => 6
            [total_amount] => 3200.00
        )

    [2] => Array
        (
            [parentid] => 26
            [parent_tree] => ,18,19,21,22,23,24,25,26
            [uid] => 29
            [username] => z00011
            [order_id] => 6
            [product_id] => 3
            [total_amount] => 400.00
        )

    [3] => Array
        (
            [parentid] => 23
            [parent_tree] => ,18,19,21,22,23
            [uid] => 24
            [username] => z00007
            [order_id] => 8
            [product_id] => 5
            [total_amount] => 1600.00
        )

    [4] => Array
        (
            [parentid] => 24
            [parent_tree] => ,18,19,21,22,23,24
            [uid] => 25
            [username] => z00008
            [order_id] => 10
            [product_id] => 4
            [total_amount] => 800.00
        )

    [5] => Array
        (
            [parentid] => 25
            [parent_tree] => ,18,19,21,22,23,24,25
            [uid] => 26
            [username] => z00009
            [order_id] => 12
            [product_id] => 3
            [total_amount] => 400.00
        )

)
        */ 
        //初始化 
        $commission ='';
       $tmp_parent_tree = [];
       $parentUserInfo = []; 
        
    foreach ($premiumRecords as $record) {
        //对订单逐个处理
        //如果 parentid 为0 这个用户就是0级用户，没上级，不参与返佣分配，跳出循环
        if ($record['parentid'] == 0) {
            continue;
        }
        //第一个条件，，，如果这个保费订单的用户， 所在等级是 超过 1初学者和 2 初学专员，就固定返佣金： 保费 * 30% *10% 
        //因为浮动等级 只针对 1初学者和 2 初学专员 有效，所以其他等级不参与

        if($record['product_id'] > 2){
             //写入日志，
             $msg =" 订单：{$record['order_id']} ，当前用户 职位等级：{$record['product_id']} ，固定返佣金： 保费 * 30% *10% ";
             file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
            //保费 除2 
            if($record['have_need_return'] =='1') {
                $commission = ($record['total_amount']/2) * 0.30 * 0.10;
            } else {
                $commission = $record['total_amount'] * 0.30 * 0.10;
            }
            //因为这个人等级 大于 1初学者和 2 初学专员 所以 直接返佣金： 保费 * 30% *10% 

             $tmp_parent_tree = explode(',', $record['parent_tree']);
             // 去掉空值并按数值升序（值越大越靠前） 即 追溯上级来处理
             $tmp_parent_tree = array_values(array_filter($tmp_parent_tree, function ($v) {
                 return trim((string)$v) !== '';
             }));
             $tmp_parent_tree = array_map('intval', $tmp_parent_tree);
             arsort($tmp_parent_tree);
             foreach($tmp_parent_tree as $k =>$parent_id){
                $parentUserInfo = getParentUserInfo($parent_id);
                if($parentUserInfo){
                    //判断 如果上级用户的职位等级没有或少于这个用户，就结束循环

                    if (!isset($parentUserInfo['product_id']) || intval($parentUserInfo['product_id']) <= 0) {
                        //上级没有订购等级，跳过当前上级，继续找更上级
                        $msg = "--= 订单：{$record['order_id']} ，当前用户职位等级：{$record['product_id']} ，上级无订购等级，跳过继续：上级用户 " . $parentUserInfo['username'];
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        continue;
                    }
                    if (intval($parentUserInfo['product_id']) < intval($record['product_id'])) {
                        //上级等级低于当前用户，结束整条上级链
                        $msg = "--= 订单：{$record['order_id']} ，当前用户职位等级：{$record['product_id']} ，上级用户职位等级：{$parentUserInfo['product_id']} ，低于当前用户，结束循环：上级用户 " . $parentUserInfo['username'];
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        break;
                    }

                    //正常 -- 返佣金给上级用户：更新 member.edc_point 并写入积分变动表
                    $parentEdcBefore = isset($parentUserInfo['edc_point']) ? floatval($parentUserInfo['edc_point']) : 0;
                    $parentEdcAfter = $parentEdcBefore + $commission;
                    $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                    $updateResult = $GLOBALS['db']->query($updateSql);
                    if ($updateResult === false) {
                        $msg = "返佣失败：更新上级EDC积分失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        $totalFailed++;
                        continue;
                    }

                    $edcRecordData = array(
                        'user_id' => intval($parent_id),
                        'username' => isset($parentUserInfo['username']) ? $GLOBALS['db']->escape_string($parentUserInfo['username']) : '',
                        'amount' => $commission,
                        'type' => 1,
                        'create_time' => date('Y-m-d H:i:s')
                    );
                    $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);
                    if (!$edcRecordId) {
                        $msg = "返佣失败：写入积分变动表失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        $totalFailed++;
                        continue;
                    }

                    $msg = "返佣成功：订单：{$record['order_id']}，上级ID：{$parent_id}，返佣金额：{$commission}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                    echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                    $totalSuccess++;

                }
             
        }
        }
        else{
            // 这里开始比较复杂 
            $msg =" 订单：{$record['order_id']} ，当前用户 职位等级：{$record['product_id']} --- 开始处理复杂情况 ";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);

            $tmp_parent_tree = explode(',', $record['parent_tree']);
            // 去掉空值并按数值升序（值越大越靠前） 即 追溯上级来处理
            $tmp_parent_tree = array_values(array_filter($tmp_parent_tree, function ($v) {
                return trim((string)$v) !== '';
            }));
            $tmp_parent_tree = array_map('intval', $tmp_parent_tree);
            arsort($tmp_parent_tree);

            foreach($tmp_parent_tree as $k =>$parent_id){
               
                $parentUserInfo = getParentUserInfo($parent_id);
                if($parentUserInfo){
                    //判断 如果上级用户的职位等级没有或少于这个用户，就结束循环
                    if (!isset($parentUserInfo['product_id']) || intval($parentUserInfo['product_id']) <= 0) {
                        //上级没有订购等级，跳过当前上级，继续找更上级
                        $msg = "--= 订单：{$record['order_id']} ，当前用户职位等级：{$record['product_id']} ，上级无订购等级，跳过继续：上级用户 " . $parentUserInfo['username'];
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        continue;
                    }
                    if (intval($parentUserInfo['product_id']) < intval($record['product_id'])) {
                        //上级等级低于当前用户，结束整条上级链
                        $msg = "--= 订单：{$record['order_id']} ，当前用户职位等级：{$record['product_id']} ，上级用户职位等级：{$parentUserInfo['product_id']} ，低于当前用户，结束循环：上级用户 " . $parentUserInfo['username'];
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        break;
                    }
                    //同样 ，如果上级 的级别的 1 和 2  也不返佣
                    if($parentUserInfo['product_id'] == 1 || $parentUserInfo['product_id'] == 2){
                        //上级等级为 1 和 2 ，不返佣
                        continue;
                    }

                     //最近一个值为 直属上级 
                     if($k == count($tmp_parent_tree) - 1){
                        //直属上级
                         if($parentUserInfo['product_id'] > 2){
                            // 按等级 返保费 
                            
                         if($record['have_need_return'] =='1') { 
                            $commission = ($record['total_amount']/2) * 0.30 * $levelRate[$parentUserInfo['product_id']];
                         } else {
                            $commission = $record['total_amount'] * 0.30 * $levelRate[$parentUserInfo['product_id']];
                         }
                            
                            //写入日志
                            $msg = "UID:".$record['uid']." 直属上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 {$levelRate[$parentUserInfo['product_id']]}";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            //更新上级积分
                            $parentEdcBefore = isset($parentUserInfo['edc_point']) ? floatval($parentUserInfo['edc_point']) : 0;
                            $parentEdcAfter = $parentEdcBefore + $commission;
                            $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                            $updateResult = $GLOBALS['db']->query($updateSql);
                            if ($updateResult === false) {
                                $msg = "返佣失败：更新上级EDC积分失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                                $totalFailed++;
                                continue;
                            }
                            //写入积分变动表
                            $edcRecordData = array(
                                'user_id' => intval($parent_id),
                                'username' => isset($parentUserInfo['username']) ? $GLOBALS['db']->escape_string($parentUserInfo['username']) : '',
                                'amount' => $commission,
                                'type' => 1,
                                'create_time' => date('Y-m-d H:i:s')
                            );
                            $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);
                            if (!$edcRecordId) {
                                $msg = "返佣失败：写入积分变动表失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                                $totalFailed++;
                                continue;
                            }
                            $msg = "直属上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 {$levelRate[$parentUserInfo['product_id']]} --- 返佣成功：订单：{$record['order_id']}，上级ID：{$parent_id}，返佣金额：{$commission}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            $totalSuccess++;

                        }
                         else{
                              if($record['have_need_return'] =='1') { 
                                  $commission = ($record['total_amount']/2) * 0.30 * 0.10;

                              } else {
                                  $commission = $record['total_amount'] * 0.30 * 0.10;

                              }
                            //写入日志
                            $msg = "直属上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 0.10";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            //更新上级积分
                            $parentEdcBefore = isset($parentUserInfo['edc_point']) ? floatval($parentUserInfo['edc_point']) : 0;
                            $parentEdcAfter = $parentEdcBefore + $commission;
                            $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                            $updateResult = $GLOBALS['db']->query($updateSql);
                            if ($updateResult === false) {
                                $msg = "返佣失败：更新上级EDC积分失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                                $totalFailed++;
                                continue;
                            }
                            //写入积分变动表
                            $edcRecordData = array(
                                'user_id' => intval($parent_id),
                                'username' => isset($parentUserInfo['username']) ? $GLOBALS['db']->escape_string($parentUserInfo['username']) : '',
                                'amount' => $commission,
                                'type' => 1,
                                'create_time' => date('Y-m-d H:i:s')
                            );
                            $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);
                            if (!$edcRecordId) {
                                $msg = "返佣失败：写入积分变动表失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                                $totalFailed++;
                                continue;
                            }
                            $msg = "直属上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 0.10 --- 返佣成功：订单：{$record['order_id']}，上级ID：{$parent_id}，返佣金额：{$commission}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            $totalSuccess++;
                            continue;
                        }
                     }
                     else{
                        //其它上级
                          if($record['have_need_return'] =='1') { 
                            $commission = ($record['total_amount']/2) * 0.30 * 0.10;
                          } else {
                            $commission = $record['total_amount'] * 0.30 * 0.10;

                          }
                        //写入日志
                        $msg = "UID:".$record['uid']."其它上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 0.10";
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        //更新上级积分
                        $parentEdcBefore = isset($parentUserInfo['edc_point']) ? floatval($parentUserInfo['edc_point']) : 0;
                        $parentEdcAfter = $parentEdcBefore + $commission;
                        $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                        $updateResult = $GLOBALS['db']->query($updateSql);

                        if ($updateResult === false) {
                            $msg = "返佣失败：更新上级EDC积分失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            $totalFailed++;
                            continue;
                        }
                        //写入积分变动表
                        $edcRecordData = array(
                            'user_id' => intval($parent_id),
                            'username' => isset($parentUserInfo['username']) ? $GLOBALS['db']->escape_string($parentUserInfo['username']) : '',
                            'amount' => $commission,
                            'type' => 1,
                            'create_time' => date('Y-m-d H:i:s')
                        );
                        $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);
                        
                        if (!$edcRecordId) {
                            $msg = "返佣失败：写入积分变动表失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                            $totalFailed++;
                            continue;
                        }
                        $msg = "UID:".$record['uid']." 其它上级：{$parentUserInfo['username']} ，职位等级：{$parentUserInfo['product_id']} ，返佣金额：{$commission} --- 按等级 返保费,费率 0.10 --- 返佣成功：订单：{$record['order_id']}，上级ID：{$parent_id}，返佣金额：{$commission}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";

                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
                        $totalSuccess++;
                        continue;

                    } 



                }



            }
 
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


//根据 父ID 取得 父用户信息 和所属订单
function getParentUserInfo($userId){
    global $GLOBALS;

    global $logFile;
    // product_id 使用“有效订单中的最高等级”来判定，避免 left join orders 取到旧单/随机单
    $sql = "SELECT
                m.id,
                m.username,
                m.parentid,
                m.parent_tree,
                m.edc_point,
                (
                    SELECT MAX(o2.product_id)
                    FROM orders o2
                    WHERE o2.user_id = m.id
                      AND o2.status IN (0,1,2)
                ) AS product_id
            FROM caipiao_member m
            WHERE m.id = " . intval($userId) . "
            LIMIT 1";
    $result = $GLOBALS['db']->query($sql);
    if ($result === false) {
        return false;
    }
    //SQL 写入日志 '
    $msg = "查询用户信息：{$sql}";
    echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);


    return mysqli_fetch_assoc($result);
}


//普通返佣 函数
function commonCommission($userId, $amount){
    global $GLOBALS;
    $sql = "SELECT m.parentid, m.parent_tree FROM caipiao_member as m left join orders as o on m.id = o.user_id WHERE m.id = " . $userId;
    $result = $GLOBALS['db']->query($sql);
    if ($result === false) {
        return false;
    }
    return mysqli_fetch_assoc($result);
}
