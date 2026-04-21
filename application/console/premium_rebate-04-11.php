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
$yesterday =    date('Y-m-d', strtotime('-1 day'));  // date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day')); // date('Y-m-d', time()); // date('Y-m-d', strtotime('-1 day'));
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

/** 后五级直推：从订单用户沿链到该上级的 hop 数上限 */
define('PREMIUM_REBATE_MAX_DIRECT_HOPS', 5);
/** edc_point_record：极差明细（仅记账，amount=0 与 type=1 实发区分） */
define('EDC_POINT_TYPE_JICHA_DETAIL', 34);

// 开始事务
$GLOBALS['db']->startTransaction();

$tmp_parent_tree = [];
$i = 1;

$parentId =     $parentTree = '';
$totalFailed = 0;
$totalSuccess = 0;
/** 极差去重：本批次内同一上级 + 同一路径下级（child_id）只入账一次，避免多条流水重复加 */
$premiumRebateParentChildDone = [];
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

    // 根→…→订单用户（极差用）
    $chainIdsOrder = premiumRebateParseChainIds($order['parent_tree'], (int) $order['user_id']);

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
        if (!$p) {
            continue;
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
                  ' 之间存在更高等级下级（高于目标上级 pro_id=' . $p['pro_id'] . '），跳过当前上级返佣';
            echo $msg . PHP_EOL;
            file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            continue;
        }

        $isSameLevelParent = ((int) $p['pro_id'] === (int) $order['pro_id']);
        // 平级也吃本单保费佣金；但处理完该平级后，不再继续给其上级发本单返佣
        if ($isSameLevelParent) {
            $msg = '命中平级：上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位：' . $p['pro_title']
                . '；返佣会员：' . $order['username'] . ' ID：' . $order['user_id']
                . ' 职位：' . $order['pro_title'] . '。本单按保费规则处理当前平级，处理后停止向上分发。' . PHP_EOL;
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
        }

        // 上级 pro_id>2：先保费返佣；若本单同时满足极差条件，再发一笔极差返佣（可并存，与 premium_rebate.php 顺序一致）
        if ($p['pro_id'] > 2) {
            $msg = '上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 上级职位有等级 ，返佣会员：' . $order['username'] . '  ID：' . $order['user_id'] . ' 职位 ：' . $order['pro_title'] . '  上级职位：' . $p['pro_title'] . PHP_EOL . "\n" . PHP_EOL . "\n";
            echo $msg;
            file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

            // ---------- 1. 保费返佣 ----------
            $premiumRule = premiumRebateResolvePremiumRule($parent_id, $p, $order, $levelRate, $chainIdsOrder);
            if ($premiumRule !== null && $premiumRule['commission'] > 0) {
                $halfTag = ($order['have_need_return'] == '1') ? '【保单只有一半保费】' : '【保单全拿保费】';
                $ex1 = $msg = '【保费佣金·' . $premiumRule['rule_label'] . '】上级：' . $p['username'] . ' ID：' . $p['id'] . ' 职位：' . $p['pro_title']
                    . ' 返佣会员：' . $order['username'] . ' ID：' . $order['user_id']
                    . ' 比例：' . $premiumRule['rate_used'] . ' 金额：' . $premiumRule['commission'] . ' ' . $halfTag . PHP_EOL . "\n";
                echo $msg;
                file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

                $pPay = getParentUserInfo($parent_id);
                if ($pPay) {
                    $parentEdcBefore = isset($pPay['edc_point']) ? floatval($pPay['edc_point']) : 0;
                    $parentEdcAfter = $parentEdcBefore + (float) $premiumRule['commission'];
                    $GLOBALS['db']->query("UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id));
                    $edcRecordId = $GLOBALS['db']->insert('edc_point_record', array(
                        'user_id' => intval($parent_id),
                        'username' => $pPay['username'],
                        'amount' => (float) $premiumRule['commission'],
                        'type' => 1,
                        'ex1' => $ex1,
                        'create_time' => date('Y-m-d H:i:s'),
                    ));
                    if (!$edcRecordId) {
                        $msg = "保费佣金写入失败：订单：{$order['order_id']}，上级ID：{$parent_id}";
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
                        $totalFailed++;
                    } else {
                        $msg = "保费佣金成功：订单：{$order['order_id']}，上级ID：{$parent_id}，金额：{$premiumRule['commission']}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
                        echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
                        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
                        $totalSuccess++;
                    }
                }
            }

            if ($isSameLevelParent) {
                if ($premiumRule !== null && $premiumRule['commission'] > 0) {
                    $msg = '平级节点已发放保费佣金：停止继续处理该订单更上级返佣。订单：' . $order['order_id'] . ' 平级上级ID：' . $parent_id;
                    echo $msg . PHP_EOL;
                    file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
                    break;
                }

                $msg = '命中同级祖先但本次未发放保费佣金：继续向下一个上级节点查找（避免挡住后续直属同级）。订单：'
                    . $order['order_id'] . ' 当前上级ID：' . $parent_id;
                echo $msg . PHP_EOL;
                file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            }

            // // ---------- 2. 极差返佣（本单基数；与保费独立，可叠加）----------
            // $diffResult = premiumRebateComputeDifferential($order, (int) $parent_id, $p, $levelRate, $chainIdsOrder);

            // if ($diffResult === null) {
            //     $msg = '极差：链路上无法定位上级/下级，本单不发极差。上级ID：' . $parent_id . ' 订单用户：' . $order['user_id'];
            //     echo $msg . PHP_EOL;
            //     file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            // } elseif (!empty($diffResult['skip_reason'])) {
            //     $msg = '极差：' . $diffResult['skip_reason'] . ' 上级：' . $p['username'] . ' ID：' . $parent_id;
            //     echo $msg . PHP_EOL;
            //     file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            // } else {
            //     $commission = (float) $diffResult['commission'];
            //     if ($commission <= 0) {
            //         $msg = '极差为0：rateP=' . $diffResult['rate_p'] . ' rateC=' . $diffResult['rate_c'] . ' 上级ID：' . $parent_id;
            //         echo $msg . PHP_EOL;
            //         file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            //     } else {
            //         $childIdForDedupe = (int) ($diffResult['child_id'] ?? 0);
            //         $dedupeKey = (int) $parent_id . ':' . $childIdForDedupe;
            //         if ($childIdForDedupe > 0 && isset($premiumRebateParentChildDone[$dedupeKey])) {
            //             $msg = '极差去重：本批次已对上级ID ' . $parent_id . ' 路径下级ID ' . $childIdForDedupe . ' 入账，跳过重复。当前订单：' . $order['order_id'] . ' 返佣会员：' . $order['user_id'];
            //             echo $msg . PHP_EOL;
            //             file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            //         } else {
            //             $halfTag = ($order['have_need_return'] == '1') ? '【保单只有一半保费】' : '【保单全拿保费】';
            //             $childLabel = '来自下级：' . ($diffResult['child_username'] ?? '') . ' ID：' . $diffResult['child_id']
            //                 . ' 职位：' . ($diffResult['child_pro_title'] ?? '');
            //             $ex1 = $msg = '【极差返佣】上级：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title']
            //                 . ' ' . $childLabel . ' (rateC=' . $diffResult['rate_c'] . ') rateP=' . $diffResult['rate_p']
            //                 . ' 极差=' . $diffResult['diff'] . ' 金额：' . $commission . ' ' . $halfTag . PHP_EOL . "\n" . PHP_EOL . "\n";
            //             echo $msg;
            //             file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

            //             $pJ = getParentUserInfo($parent_id);
            //             if (!$pJ) {
            //                 continue;
            //             }
            //             $parentEdcBefore = isset($pJ['edc_point']) ? floatval($pJ['edc_point']) : 0;
            //             $parentEdcAfter = $parentEdcBefore + $commission;
            //             $GLOBALS['db']->query("UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id));

            //             $edcRecordId = $GLOBALS['db']->insert('edc_point_record', array(
            //                 'user_id' => intval($parent_id),
            //                 'username' => $pJ['username'],
            //                 'amount' => $commission,
            //                 'type' => 1,
            //                 'ex1' => $ex1,
            //                 'create_time' => date('Y-m-d H:i:s'),
            //             ));

            //             if (!$edcRecordId) {
            //                 $msg = "极差返佣失败：写入积分变动表失败，订单：{$order['order_id']}，上级ID：{$parent_id}";
            //                 echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
            //                 file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
            //                 $totalFailed++;
            //             } else {
            //                 if ($childIdForDedupe > 0) {
            //                     $premiumRebateParentChildDone[$dedupeKey] = true;
            //                 }
            //                 $msg = "极差返佣成功：订单：{$order['order_id']}，上级ID：{$parent_id}，金额：{$commission}，上级 EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
            //                 echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
            //                 file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);
            //                 $totalSuccess++;
            //             }
            //         }
            //     }
            // }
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

function premiumRebateLevelRateValue($proId, $levelRate)
{
    $proId = (int) $proId;
    if ($proId <= 2) {
        return 0.0;
    }
    return isset($levelRate[$proId]) ? (float) $levelRate[$proId] : 0.0;
}

/**
 * 解析为根→…→当前用户的 ID 数组（末尾为订单用户）。
 */
function premiumRebateParseChainIds($parentTree, $buyerId)
{
    $buyerId = (int) $buyerId;
    $parts = explode(',', (string) $parentTree);
    $ids = array_values(array_filter($parts, function ($v) {
        return trim((string) $v) !== '';
    }));
    $ids = array_map('intval', $ids);
    if ($buyerId > 0 && (empty($ids) || (int) end($ids) !== $buyerId)) {
        $ids[] = $buyerId;
    }
    return $ids;
}

/**
 * 链上从祖先下标 $iAncestor 到后代下标 $iDesc 每一环是否均为直推（child.parentid == parent）。
 */
function premiumRebateIsDirectChainSegment(array $chainIds, $iAncestor, $iDesc)
{
    $iAncestor = (int) $iAncestor;
    $iDesc = (int) $iDesc;
    if ($iAncestor >= $iDesc) {
        return false;
    }
    for ($k = $iAncestor; $k < $iDesc; $k++) {
        $parentOnChain = (int) $chainIds[$k];
        $childOnChain = (int) $chainIds[$k + 1];
        $childRow = getParentUserInfo($childOnChain);
        if (!$childRow || (int) $childRow['parentid'] !== $parentOnChain) {
            return false;
        }
    }
    return true;
}

function premiumRebateOrderEffectiveBase(array $order)
{
    $a = (float) $order['amount'];
    if (isset($order['have_need_return']) && $order['have_need_return'] == '1') {
        return $a / 2.0;
    }
    return $a;
}

/**
 * P 与付款人之间（不含 P 与付款人）是否存在后五级（pro_id>2）。
 */
function premiumRebateNobodyHouFiveBetween(array $chainIds, $iParent, $iBuyer)
{
    $iParent = (int) $iParent;
    $iBuyer = (int) $iBuyer;
    if ($iParent >= $iBuyer - 1) {
        return true;
    }
    for ($k = $iParent + 1; $k <= $iBuyer - 1; $k++) {
        $u = getParentUserInfo((int) $chainIds[$k]);
        if (!$u) {
            return false;
        }
        if ((int) $u['pro_id'] > 2) {
            return false;
        }
    }
    return true;
}

/**
 * 链上从 P 的下一环起直至付款人（含付款人），是否均为后五级（pro_id>2）。
 */
function premiumRebateAllHouFiveFromChildToBuyer(array $chainIds, $iParent, $iBuyer)
{
    $iParent = (int) $iParent;
    $iBuyer = (int) $iBuyer;
    if ($iParent >= $iBuyer) {
        return false;
    }
    for ($k = $iParent + 1; $k <= $iBuyer; $k++) {
        $u = getParentUserInfo((int) $chainIds[$k]);
        if (!$u || (int) $u['pro_id'] <= 2) {
            return false;
        }
    }
    return true;
}

/**
 * 保费佣金（按订单用户职级分流）：
 * - 订单用户 pro_id 在 3~7：只允许直属上级（hops=1）拿保费佣金。
 * - 订单用户 pro_id<=2：先判规则2（直推后五级），否则规则1（紧邻前两级：中间无后五级）。
 *
 * @return array|null { commission, rate_used, rule_label }
 */
function premiumRebateResolvePremiumRule($parentId, array $p, array $order, array $levelRate, array $chainIds)
{
    global $logFile;
    $buyerId = (int) $order['user_id'];
    $parentId = (int) $parentId;
    $orderId = isset($order['order_id']) ? (string) $order['order_id'] : '';
    $logPrefix = '[保费规则命中] order=' . $orderId . ' buyer=' . $buyerId . ' buyerPro='
        . (isset($order['pro_id']) ? (int) $order['pro_id'] : 0)
        . ' parent=' . $parentId . ' parentPro=' . (isset($p['pro_id']) ? (int) $p['pro_id'] : 0);

    if (empty($chainIds)) {
        $msg = $logPrefix . ' 未命中：chainIds 为空';
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return null;
    }
    $iBuyer = array_search($buyerId, $chainIds, true);
    $iParent = array_search($parentId, $chainIds, true);
    if ($iBuyer === false || $iParent === false || $iParent >= $iBuyer) {
        $msg = $logPrefix . ' 未命中：链路定位失败';
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return null;
    }
    $hops = $iBuyer - $iParent;
    $buyerProId = isset($order['pro_id']) ? (int) $order['pro_id'] : 0;
    $rateP = premiumRebateLevelRateValue($p['pro_id'], $levelRate);
    if ($rateP <= 0) {
        $msg = $logPrefix . ' 未命中：上级 rate<=0';
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return null;
    }
    $base = premiumRebateOrderEffectiveBase($order);

    if ($buyerProId >= 3 && $buyerProId <= 7) {
        if ($hops === 1 && premiumRebateIsDirectChainSegment($chainIds, $iParent, $iBuyer)) {
            $commission = $base * 0.30 * $rateP;
            $msg = $logPrefix . ' 命中：后五级买家仅直属'
                . ' hops=' . $hops . ' base=' . $base . ' rate=' . $rateP . ' commission=' . $commission;
            echo $msg . PHP_EOL;
            file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            return array(
                'commission' => $commission,
                'rate_used' => $rateP,
                'rule_label' => '后五级仅直属',
            );
        }

        $msg = $logPrefix . ' 未命中：buyerPro在3-7，仅直属可拿(hops=' . $hops . ')';
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return null;
    }

    if ($hops <= PREMIUM_REBATE_MAX_DIRECT_HOPS
        && premiumRebateIsDirectChainSegment($chainIds, $iParent, $iBuyer)
        && premiumRebateAllHouFiveFromChildToBuyer($chainIds, $iParent, $iBuyer)) {
        $commission = $base * 0.30 * $rateP;
        $msg = $logPrefix . ' 命中：直推后五级'
            . ' hops=' . $hops . ' base=' . $base . ' rate=' . $rateP . ' commission=' . $commission;
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return array(
            'commission' => $commission,
            'rate_used' => $rateP,
            'rule_label' => '直推后五级',
        );
    }

    if (premiumRebateNobodyHouFiveBetween($chainIds, $iParent, $iBuyer)) {
        $commission = $base * 0.30 * $rateP;
        $msg = $logPrefix . ' 命中：紧邻前两级'
            . ' hops=' . $hops . ' base=' . $base . ' rate=' . $rateP . ' commission=' . $commission;
        echo $msg . PHP_EOL;
        file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
        return array(
            'commission' => $commission,
            'rate_used' => $rateP,
            'rule_label' => '紧邻前两级',
        );
    }

    $msg = $logPrefix . ' 未命中：不满足紧邻前两级';
    echo $msg . PHP_EOL;
    file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
    return null;
}

/**
 * 极差：(rateP - rateC) * 保费基数 * 30%；非整段直推不返；超过后五级不返。
 *
 * @return array|null
 */
function premiumRebateComputeDifferential(array $order, $parentId, array $p, array $levelRate, array $chainIds)
{
    $buyerId = (int) $order['user_id'];
    $parentId = (int) $parentId;
    if (empty($chainIds)) {
        return null;
    }

    $iBuyer = array_search($buyerId, $chainIds, true);
    $iParent = array_search($parentId, $chainIds, true);
    if ($iBuyer === false || $iParent === false || $iParent >= $iBuyer) {
        return null;
    }

    $hops = $iBuyer - $iParent;
    if ($hops > PREMIUM_REBATE_MAX_DIRECT_HOPS) {
        return [
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => 0.0,
            'diff' => 0.0,
            'child_id' => 0,
            'skip_reason' => '超过五级直推（hop=' . $hops . '）',
        ];
    }

    if (!premiumRebateIsDirectChainSegment($chainIds, $iParent, $iBuyer)) {
        return [
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => 0.0,
            'diff' => 0.0,
            'child_id' => 0,
            'skip_reason' => '非直推链（从上级到订单用户非环环直推）',
        ];
    }

    $iChild = $iParent + 1;
    $childId = (int) $chainIds[$iChild];
    $childRow = getParentUserInfo($childId);
    if (!$childRow) {
        return null;
    }

    $rateP = premiumRebateLevelRateValue($p['pro_id'], $levelRate);
    $rateC = premiumRebateLevelRateValue($childRow['pro_id'], $levelRate);
    $diff = max(0.0, $rateP - $rateC);

    $base = (float) $order['amount'];
    if (isset($order['have_need_return']) && $order['have_need_return'] == '1') {
        $base = $base / 2.0;
    }
    $commission = $base * 0.30 * $diff;

    return [
        'commission' => $commission,
        'rate_p' => $rateP,
        'rate_c' => $rateC,
        'diff' => $diff,
        'child_id' => $childId,
        'child_username' => isset($childRow['username']) ? (string) $childRow['username'] : '',
        'child_pro_title' => isset($childRow['pro_title']) ? (string) $childRow['pro_title'] : '',
        'skip_reason' => '',
    ];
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
