<?php

/**
 * 每日高级返佣结算程序 - 每天 00:10 执行
 * 
 
 * 业务规则：
 * 本程序是根据 member 表 的pro_id 和 pro_title 来确定返佣比例，然后根据 member 表的 username 来确定返佣金额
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


//  echo  isMeetHighLevelUser(254, 212, '212,243,244,245,246,247,248,249,250,251,252,253,254'); 
// die("K"); 

//当前用户:254和目标父ID :252之间只有 1个的职位等级。使用等级比例 ：0.5--用户树,212,243,244,245,246,247,248,249,250,251,252,253,254上级：v00010  ID：252 职位 ：一级管理 上级职位有等级 ，返佣会员：v00012  ID：254 职位 ：初学专员  上级职位：一级管理 拿等级比例 0.5 【拿保费一半】    保费 ：15




// 定义日志文件路径：logs/daily_profit_settle/YYYY-MM-DD.log
$logDir = APP_PATH . '/logs/premium_rebate';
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
echo "[" . $startTime . "] 开始执行每日高级返佣结算程序\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行每日高级返佣结算程序\n", FILE_APPEND | LOCK_EX);



// 计算昨天的日期范围（00:00:00 到 23:59:59） create_time
$yesterday =  '2026-04-10'; // date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day')); // date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day'));
$yesterdayStart = $yesterday . ' 00:00:00';
$yesterdayEnd = $yesterday . ' 23:59:59';



echo "-------------------------------------[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}-------------------------------------\n" . PHP_EOL . "\n";
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n", FILE_APPEND | LOCK_EX);

//取得有 担保扣费的订单  
$sql = " SELECT m.parentid,m.parent_tree,m.pro_id,m.pro_title,m.edc_point, f.uid as user_id, m.username, f.order_id, f.product_id, f.have_need_return,f.amount  FROM caipiao_fuddetail as f left join caipiao_member as m on f.uid = m.id WHERE f.type = 13 AND f.create_time >= '{$yesterdayStart}' AND f.create_time <= '{$yesterdayEnd}'   ";
$all_orders = $GLOBALS['db']->getAll($sql);

$msg = '取得保单费SQL：' . $sql . PHP_EOL . "\n" . PHP_EOL . "\n";
file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

// 按级别确定比例   职位ID和比例   只有直属才有 
$levelRate = [
    7 => 0.90,
    6 => 0.70,
    5 => 0.60,
    4 => 0.50,
    3 => 0.40,
];



// 开始事务
$GLOBALS['db']->startTransaction();

$tmp_parent_tree = [];
$i = 1;

$parentId =     $parentTree = '';
$totalFailed = 0;
$totalSuccess = 0;
//按订单来处理了
foreach ($all_orders as $k => $order) {

    //取得订单的上级 
    $parentId = $order['parentid'];
    $parentTree = $order['parent_tree'];


    // 去掉空值并按数值升序（值越大越靠前） 即 追溯上级来处理
    // 表里的结构有可能： ,72,211,214,215,216,217,218,219,220,221,222,223

    $tmp_parent_tree = explode(',', $parentTree);

    $tmp_parent_tree = array_values(array_filter($tmp_parent_tree, function ($v) {
        return trim((string)$v) !== '';
    }));
    $tmp_parent_tree = array_map('intval', $tmp_parent_tree);

    // if ($i > 4) {
    //     break;
    // }

    echo  $msg =  '取得上级树： 原值' . $order['parent_tree'] . ' 处理后：' . implode(',', $tmp_parent_tree) . PHP_EOL . "\n" . PHP_EOL . "\n";

    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);


    // 处理成数组， 72,211,214,215,216,217,218,219,220,221,222,223 
    $commission = 0;

    //遍历 上级树 
    foreach ($tmp_parent_tree as $kk => $parent_id) {
        if ($parent_id <= 0) {
            continue;
        }
        $p = getParentUserInfo($parent_id);
        if ($p) {
            $msg = '-- 上级用户：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
        }
        //如果上级的职位 比 本产生保费订单的用户 职位低 ，则不返佣
        if ($p['pro_id'] < $order['pro_id']) {
            $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位比 本产生保费订单的用户 职位低 ，不返佣：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
            //应该是结束循环
            continue;
            // break 1; //结束循环
        }

        //如果上级是 1 和 2 ，则不返佣
        if ($p['pro_id'] == 1 || $p['pro_id'] == 2) {
            $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位是 1 和 2 ，不返佣：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
            continue;
        }
        $hasBigger = hasBiggerDownlineBetween(
            $order['user_id'],
            $parent_id,
            (int)$p['pro_id'],
            $order['parent_tree'] . ',' . $order['user_id']
        );
        
        if ($hasBigger) {
            $msg = '命中拦截：当前用户 ' . $order['user_id'] . ' 到目标上级 ' . $parent_id .
                  ' 之间存在更高等级下级（高于目标上级 pro_id=' . $p['pro_id'] . '），本订单后续上级全部不返佣';
            echo $msg . PHP_EOL;
            file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
           // break; // 关键：当前订单后续上级都不返
           continue;
        }

        //如果相等，平级返佣
        if ($p['pro_id'] == $order['pro_id']) {
            // $commission = $order['amount'] * 0.30 * 0.10;
            $msg = '平级返佣：上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 平级返佣：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  平级返佣 另处理' . $commission . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

            //平级拿的是团队佣金，， 另一程序处理。
            continue;

        }

        //如果上级是 有等级的 
        if ($p['pro_id'] > 2) {
            $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位有等级 ，返佣会员：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

            if ($order['pro_id'] <= 2) {
                //如果本单的会员是 1 和2 
                // 拿 等级比例 保费*30%*等级比例
                //再加的条件： 如果当前用户和目标父ID之间，有超过1个的 就用 10%
                $str = '';
                if ($order['have_need_return'] == '1') {
                    //再加的条件： 如果当前用户和目标父ID之间，有超过1个的 就用 10% 
                    if (isMeetHighLevelUser($order['user_id'], $parent_id, $order['parent_tree'] . ',' . $order['user_id']) >= 1) {
                        $commission = ($order['amount'] / 2) * 0.30 * 0.10;


                        $msg2 = '当前用户:' . $order['user_id'] . '和目标父ID :' . $parent_id . '之间有超过1个的职位等级，使用10% --用户树' . $order['parent_tree'] . ',' . $order['user_id'];
                        file_put_contents($logFile, $msg2, FILE_APPEND | LOCK_EX);

                        $str = ' 拿固定比例 10% 【保单只有一半保费】';
                    } else {
                        $msg2 = '当前用户:' . $order['user_id'] . '和目标父ID :' . $parent_id . '之间只有 1个的职位等级。使用等级比例 ：' . $levelRate[$p['pro_id']] . '--用户树' . $order['parent_tree'] . ',' . $order['user_id'];

                        file_put_contents($logFile, $msg2, FILE_APPEND | LOCK_EX);

                        $commission = ($order['amount'] / 2) * 0.30 * $levelRate[$p['pro_id']];
                        $str = ' 拿等级比例 ' . $levelRate[$p['pro_id']] . ' 【保单只有一半保费】';
                    }
                    // $commission = ($order['amount'] / 2) * 0.30 * $levelRate[$p['pro_id']];
                } else {
                    // $commission = $order['amount'] * 0.30 * $levelRate[$p['pro_id']];
                    // $str =' 拿等级比例 '. $levelRate[$p['pro_id']];

                    //再加的条件： 如果当前用户和目标父ID之间，有超过1个的 就用 10% 
                    if (isMeetHighLevelUser($order['user_id'], $parent_id, $order['parent_tree'] . ',' . $order['user_id']) >= 1) {
                        $commission = $order['amount'] * 0.30 * 0.10;


                        $msg2 = '当前用户:' . $order['user_id'] . '和目标父ID :' . $parent_id . '之间有超过1个的职位等级，使用10% --用户树' . $order['parent_tree'] . ',' . $order['user_id'];
                        file_put_contents($logFile, $msg2, FILE_APPEND | LOCK_EX);

                        $str = ' 拿固定比例 10% 【保单全拿保费】';
                    } else {
                        $msg2 = '当前用户:' . $order['user_id'] . '和目标父ID :' . $parent_id . '之间只有 1个的职位等级。使用等级比例 ：' . $levelRate[$p['pro_id']] . '--用户树' . $order['parent_tree'] . ',' . $order['user_id'];

                        file_put_contents($logFile, $msg2, FILE_APPEND | LOCK_EX);

                        $commission = $order['amount']  * 0.30 * $levelRate[$p['pro_id']];
                        $str = ' 拿等级比例 ' . $levelRate[$p['pro_id']] . ' 【保单全拿保费】';
                    }
                }
                $ex1 = $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位有等级 ，返佣会员：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . $str . '    保费 ：' . $commission . PHP_EOL . "\n" . PHP_EOL . "\n";
                echo $msg;
                file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

                //更新上级积分
                $parentEdcBefore = isset($p['edc_point']) ? floatval($p['edc_point']) : 0;
                $parentEdcAfter = $parentEdcBefore + $commission;
                $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                $updateResult = $GLOBALS['db']->query($updateSql);


                //写入积分变动表
                $edcRecordData = array(
                    'user_id' => intval($parent_id),
                    'username' =>  $p['username'],
                    'amount' => $commission,
                    'type' => 1,
                    'ex1' => $ex1,
                    'create_time' => date('Y-m-d H:i:s')
                );
                $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);

                if (!$edcRecordId) {
                    $msg = "返佣失败：写入积分变动表失败，订单：{$record['order_id']}，上级ID：{$parent_id}";
                    echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
                    $totalFailed++;
                    continue;
                }

                $msg = "返佣成功：订单：{$order['order_id']}，上级ID：{$parent_id}，上级账号：{$p['username']}  ID：{$p['id']} 职位 ：{$p['pro_title']}  返佣金额：{$commission}，上级 EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
                $totalSuccess++;
            } else {
                //如果有等级的  直推一级的 才是等级 保费。    其它的是固定比例 保费*30%*10%

                if ($parentId  == $parent_id) {
                    $str ='';
                    
                    if ($order['have_need_return'] == '1') {
                        $commission = ($order['amount'] / 2) * 0.30 * $levelRate[$p['pro_id']];
                        $str ="【保单只有一半保费】";
                    } else {
                        $commission = $order['amount'] * 0.30 * $levelRate[$p['pro_id']];
                        $str ="【保单全拿保费】";
                    }
                    $ex1 = $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位有等级 ，并且是【直推】， 返佣会员：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . '  拿 等级比例 ' . $levelRate[$p['pro_id']] .$str. '  保费*30%*等级比例：' . $commission . PHP_EOL . "\n" . PHP_EOL . "\n";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                } else {
 $str ='';
                    if ($order['have_need_return'] == '1') {
                        $commission = ($order['amount'] / 2) * 0.30 * 0.10;
                          $str ="【保单只有一半保费】";
                    } else {
                        $commission = $order['amount'] * 0.30 * 0.10;
                          $str ="【保单全拿保费】";
                    }
                    $ex1 = $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位有等级 ，并且是【非直推】， 返佣会员：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . '  拿 固定比例 ' .$str. '  保费*30%*10%：' . $commission . PHP_EOL . "\n" . PHP_EOL . "\n";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                }
                //更新上级积分
                $parentEdcBefore = isset($p['edc_point']) ? floatval($p['edc_point']) : 0;
                $parentEdcAfter = $parentEdcBefore + $commission;
                $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id);
                $updateResult = $GLOBALS['db']->query($updateSql);

                //写入积分变动表
                $edcRecordData = array(
                    'user_id' => intval($parent_id),
                    'username' => $p['username'],
                    'amount' => $commission,
                    'type' => 1,
                    'ex1' => $ex1,
                    'create_time' => date('Y-m-d H:i:s')
                );
                $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);

                if (!$edcRecordId) {
                    $msg = "返佣失败：写入积分变动表失败，订单：{$order['order_id']}，上级ID：{$parent_id}";
                    echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
                    $totalFailed++;
                    continue;
                }


                $msg = "返佣成功：订单：{$order['order_id']}，上级ID：{$parent_id}，上级账号：{$p['username']}  ID：{$p['id']} 职位 ：{$p['pro_title']}  返佣金额：{$commission}，上级 EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
                $totalSuccess++;
            }
        } else {
            //如果上级是 1 和 2 ，则不返佣
            $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位是 1 和 2 ，不返佣：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
            continue;
        }
    }


    $i++;
}
// 提交事务
$GLOBALS['db']->commit();
echo '-------------------------------------' . PHP_EOL . "\n" . PHP_EOL . "\n";
echo '总计返佣：' . $totalSuccess . ' 笔，失败：' . $totalFailed . ' 笔' . PHP_EOL . "\n" . PHP_EOL . "\n";
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 总计返佣：" . $totalSuccess . " 笔，失败：" . $totalFailed . " 笔\n", FILE_APPEND | LOCK_EX);
echo '-------------------------------------' . PHP_EOL . "\n" . PHP_EOL . "\n";



//取得这个会员的上级信息 
function getParentUserInfo($userId)
{
    global $GLOBALS;
    global $logFile;
    $sql = "SELECT id,parentid,parent_tree,pro_id,pro_title,edc_point,username FROM caipiao_member WHERE id = {$userId} ";
    $result = $GLOBALS['db']->getRow($sql);
    return $result;
}


/**
 * 在 parent_tree 链路上，从当前会员 $cur 沿祖先方向走到目标 $target，
 * 统计严格位于两者之间（不含 $cur、$target）的会员里 pro_id > 2 的人数。
 *
 * $parentTree 格式与主流程一致，如 ",72,211,214,...,221,222"（根在前，当前用户通常在末位）。
 * 不传 $parentTree 时用 $cur 对应会员表中的 parent_tree（若链上缺 id 则可能查不全）。
 *
 * @param int $cur 当前会员 ID（链上某一节点）
 * @param int $target 目标祖先会员 ID
 * @param string|null $parentTree 可选，订单用户或链主人的 parent_tree 原串
 * @return int 中间隔层里 pro_id > 2 的人数；无法定位链路段时返回 0
 */
function isMeetHighLevelUser($cur, $target, $parentTree = null)
{
    $cur = (int) $cur;
    $target = (int) $target;
    if ($cur <= 0 || $target <= 0 || $cur === $target) {
        return 0;
    }

    if ($parentTree === null || $parentTree === '') {
        $row = getParentUserInfo($cur);
        if (empty($row['parent_tree'])) {
            return 0;
        }
        $parentTree = $row['parent_tree'];
    }

    $parts = explode(',', (string) $parentTree);
    $ids = array_values(array_filter($parts, function ($v) {
        return trim((string) $v) !== '';
    }));
    $ids = array_map('intval', $ids);
    if (empty($ids)) {
        return 0;
    }

    $iCur = array_search($cur, $ids, true);
    $iTarget = array_search($target, $ids, true);
    if ($iCur === false || $iTarget === false) {
        return 0;
    }

    // 根在前、叶在后：从 $cur 往根走即下标减小；目标须是更靠近根的祖先
    if ($iTarget >= $iCur) {
        return 0;
    }

    $between = array_slice($ids, $iTarget + 1, $iCur - $iTarget - 1);
    if (empty($between)) {
        return 0;
    }
 

    $count = 0;
    foreach ($between as $mid) {
        if ($mid <= 0) {
            continue;
        }
        $p = getParentUserInfo($mid);
        if ($p && isset($p['pro_id']) && (int) $p['pro_id'] > 2) {
            $count++;
        }
    }

    return $count;
}


//
/**
 * 判断 cur -> target 之间（不含两端）是否存在 pro_id > $targetProId 的会员
 */
function hasBiggerDownlineBetween($cur, $target, $targetProId, $parentTree = null)
{
    $cur = (int)$cur;
    $target = (int)$target;
    $targetProId = (int)$targetProId;
    if ($cur <= 0 || $target <= 0 || $targetProId <= 0 || $cur === $target) {
        return false;
    }

    if ($parentTree === null || $parentTree === '') {
        $row = getParentUserInfo($cur);
        if (empty($row['parent_tree'])) {
            return false;
        }
        $parentTree = $row['parent_tree'];
    }

    $ids = array_map('intval', array_values(array_filter(explode(',', (string)$parentTree), function ($v) {
        return trim((string)$v) !== '';
    })));

    $iCur = array_search($cur, $ids, true);
    $iTarget = array_search($target, $ids, true);
    if ($iCur === false || $iTarget === false || $iTarget >= $iCur) {
        return false;
    }

    $between = array_slice($ids, $iTarget + 1, $iCur - $iTarget - 1);
    foreach ($between as $mid) {
        if ($mid <= 0) continue;
        $m = getParentUserInfo($mid);
        if ($m && isset($m['pro_id']) && (int)$m['pro_id'] > $targetProId) {
            return true;
        }
    }
    return false;
}
