<?php

/**
 * 级差返佣专用结算（仅级差，不做保费佣金）
 *
 * 数据源、库表、日期范围与 premium_rebate_04_01.php 一致（caipiao_fuddetail type=13）。
 * 级差规则（与 premium_rebate.php 级差段一致）：
 *   (rateP - rateC) × 路径下级团队当日有效保费 × 30%；后五级直推后五级、hop≤5；非直推无；越级停止（自下而上 break）。
 *   路径下级若为初学者/初学专员（pro_id≤2）则不算级差（与「平级无级差」并列，避免把 rateC 当 0 误放大 diff）。
 *   团队保费 = 路径下级**之下级**当日 type=13 有效保费之和（不含路径下级本人自购/自扣的担保费；半保单价已折半）。
 *
 * crontab 示例（与保费程序错开时间即可）：
 *   15 0 * * * /usr/bin/php /path/to/application/console/premium_rebate_jicha.php >> /path/to/logs/premium_rebate_jicha/cron.log 2>&1
 */

define('IN_PRJ', true);

$appPath = dirname(dirname(__DIR__));
define('APP_PATH', $appPath);

Yaf_Loader::import(APP_PATH . '/application/init.php');
$app = new Yaf_Application(APP_PATH . "/conf/application.ini", 'develop');
$app->bootstrap();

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

$logDir = APP_PATH . '/logs/premium_rebate_jicha';
if (!is_dir($logDir)) {
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/' . date('Y-m-d') . '.log';

$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行级差返佣专用结算（仅级差）\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行级差返佣专用结算（仅级差）\n", FILE_APPEND | LOCK_EX);

$yesterday = date('Y-m-d', strtotime('-1 day')); //  '2026-04-10'; // date('Y-m-d', strtotime('-1 day'));
$yesterdayStart = $yesterday . ' 00:00:00';
$yesterdayEnd = $yesterday . ' 23:59:59';

echo "-------------------------------------[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}-------------------------------------\n\n";
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 查询日期范围: {$yesterdayStart} 至 {$yesterdayEnd}\n", FILE_APPEND | LOCK_EX);

$sql = " SELECT m.parentid,m.parent_tree,m.pro_id,m.pro_title,m.edc_point, f.uid as user_id, m.username, f.order_id, f.product_id, f.have_need_return,f.amount FROM caipiao_fuddetail as f LEFT JOIN caipiao_member as m ON f.uid = m.id WHERE f.type = 13 AND f.create_time >= '{$yesterdayStart}' AND f.create_time <= '{$yesterdayEnd}' ";
$all_orders = $GLOBALS['db']->getAll($sql);
file_put_contents($logFile, '取得保单费SQL：' . $sql . "\n\n", FILE_APPEND | LOCK_EX);

$levelRate = [
    7 => 0.90,
    6 => 0.70,
    5 => 0.60,
    4 => 0.50,
    3 => 0.40,
];

define('PREMIUM_REBATE_MAX_DIRECT_HOPS', 5);

$GLOBALS['db']->startTransaction();

$totalFailed = 0;
$totalSuccess = 0;
/** @var array<string,bool> 本批次已入账的「上级ID:路径下级ID」，防止同一级差基数重复发 */
$premiumRebateParentChildDone = [];

foreach ($all_orders as $k => $order) {
    $parentTree = $order['parent_tree'];
    $tmp_parent_tree = array_map('intval', array_values(array_filter(explode(',', $parentTree), function ($v) {
        return trim((string) $v) !== '';
    })));

    echo '取得上级树： 原值' . $order['parent_tree'] . ' 处理后：' . implode(',', $tmp_parent_tree) . "\n\n";
    file_put_contents($logFile, '取得上级树：' . implode(',', $tmp_parent_tree) . "\n", FILE_APPEND | LOCK_EX);

    // 根→…→付款人，用于直推校验与级差 child 定位
    $chainIdsOrder = premiumRebateParseChainIds($order['parent_tree'], (int) $order['user_id']);
    $fullTree = $order['parent_tree'] . ',' . $order['user_id'];
    // 自靠近付款人向根遍历，遇越级 break 后更上级本单不再算级差
    $ancestorIdsTowardRoot = array_values(array_reverse($tmp_parent_tree));

    foreach ($ancestorIdsTowardRoot as $parent_id) {
        if ($parent_id <= 0) {
            continue;
        }
        $p = getParentUserInfo($parent_id);
        if (!$p) {
            continue;
        }

        if ($p['pro_id'] < $order['pro_id']) {
            continue;
        }
        if ($p['pro_id'] == 1 || $p['pro_id'] == 2) {
            continue;
        }
        if ($p['pro_id'] == $order['pro_id']) {
            continue;
        }

        if (hasBiggerDownlineBetween(
            $order['user_id'],
            $parent_id,
            (int) $p['pro_id'],
            $fullTree
        )) {
            $msg = '越级停止：用户 ' . $order['user_id'] . ' 到上级 ' . $parent_id . ' 之间存在更高职级成员，本单级差不再向上计算';
            echo $msg . PHP_EOL;
            file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            break;
        }

        // 仅当直推、hop、平级/初学者等规则通过且 commission>0 时才入账
        $diffResult = premiumRebateComputeDifferentialAggregated(
            (int) $parent_id,
            $p,
            $levelRate,
            $chainIdsOrder,
            (int) $order['user_id'],
            $yesterdayStart,
            $yesterdayEnd
        );

        if ($diffResult === null || $diffResult['commission'] <= 0 || $diffResult['skip_reason'] !== '') {
            continue;
        }

        $childIdForDedupe = (int) ($diffResult['child_id'] ?? 0);
        $dedupeKey = (int) $parent_id . ':' . $childIdForDedupe;
        if ($childIdForDedupe > 0 && isset($premiumRebateParentChildDone[$dedupeKey])) {
            $msg = '级差去重：本批次已对上级ID ' . $parent_id . ' 路径下级ID ' . $childIdForDedupe . ' 入账。订单：' . $order['order_id'];
            echo $msg . PHP_EOL;
            file_put_contents($logFile, $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            continue;
        }

        $halfTag = ($order['have_need_return'] == '1') ? '【保单只有一半保费】' : '【保单全拿保费】';
        $childLabel = '来自下级：' . ($diffResult['child_username'] ?? '') . ' ID：' . $diffResult['child_id']
            . ' 职位：' . ($diffResult['child_pro_title'] ?? '');
        $exJ = '【级差返佣·独立脚本】上级：' . $p['username'] . ' ID：' . $p['id'] . ' ' . $childLabel
            . ' 团队有效保费基数：' . $diffResult['base_volume'] . ' rateP=' . $diffResult['rate_p'] . ' rateC=' . $diffResult['rate_c']
            . ' diff=' . $diffResult['diff'] . ' 金额：' . $diffResult['commission'] . ' 订单：' . $order['order_id'] . ' ' . $halfTag . PHP_EOL;
        echo $exJ;
        file_put_contents($logFile, $exJ, FILE_APPEND | LOCK_EX);

        // 入账前再读一次 edc_point，避免与本订单前面写入不同步
        $pJ = getParentUserInfo($parent_id);
        if (!$pJ) {
            continue;
        }
        $parentEdcBefore = isset($pJ['edc_point']) ? floatval($pJ['edc_point']) : 0;
        $parentEdcAfter = $parentEdcBefore + (float) $diffResult['commission'];
        $GLOBALS['db']->query("UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($parent_id));
        $edcRecordId = $GLOBALS['db']->insert('edc_point_record', array(
            'user_id' => intval($parent_id),
            'username' => $pJ['username'],
            'amount' => (float) $diffResult['commission'],
            'type' => 34,
            'ex1' => $exJ,
            'create_time' => date('Y-m-d H:i:s'),
        ));
        if (!$edcRecordId) {
            $msg = "级差写入失败：订单：{$order['order_id']}，上级ID：{$parent_id}";
            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            $totalFailed++;
        } else {
            if ($childIdForDedupe > 0) {
                $premiumRebateParentChildDone[$dedupeKey] = true;
            }
            $msg = "级差成功：订单：{$order['order_id']}，上级ID：{$parent_id}，金额：{$diffResult['commission']}，EDC：{$parentEdcBefore} -> {$parentEdcAfter}";
            echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
            $totalSuccess++;
        }
    }
}

$GLOBALS['db']->commit();
echo '-------------------------------------' . PHP_EOL;
echo '级差结算完成：成功 ' . $totalSuccess . ' 笔，失败 ' . $totalFailed . ' 笔' . PHP_EOL;
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] 级差结算完成：成功 {$totalSuccess} 笔，失败 {$totalFailed} 笔\n", FILE_APPEND | LOCK_EX);

// ---------- 以下为与 premium_rebate.php 级差计算一致的辅助函数（修改时请两边同步） ----------

/**
 * 按会员 ID 读取 caipiao_member 一行（级差与链校验用）。
 *
 * @param int $userId 会员 id
 * @return array|null 会员字段行，无记录时为 null
 */
function getParentUserInfo($userId)
{
    global $GLOBALS;
    $sql = "SELECT id,parentid,parent_tree,pro_id,pro_title,edc_point,username FROM caipiao_member WHERE id = {$userId} ";
    return $GLOBALS['db']->getRow($sql);
}

/**
 * 职级对应的「等级比例」（保费/级差公式中的 rate）。
 * pro_id 1、2 视为无等级比例，返回 0；3–7 查 $levelRate。
 *
 * @param int   $proId     职级 id
 * @param array $levelRate [pro_id => 0.40~0.90]
 * @return float
 */
function premiumRebateLevelRateValue($proId, $levelRate)
{
    $proId = (int) $proId;
    if ($proId <= 2) {
        return 0.0;
    }
    return isset($levelRate[$proId]) ? (float) $levelRate[$proId] : 0.0;
}

/**
 * 将 parent_tree 字符串解析为 ID 数组：顺序为根在前、叶在后，末尾保证含付款人 buyerId。
 *
 * @param string $parentTree 会员表 parent_tree，逗号分隔
 * @param int    $buyerId    本单付款会员 id
 * @return int[]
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
 * 判断链上从下标 $iAncestor 到 $iDesc 的每一环是否均为直推（子节点的 parentid 等于链上上一节点 id）。
 * 级差要求整段直推，否则不发。
 *
 * @param int[] $chainIds  premiumRebateParseChainIds 的结果
 * @param int   $iAncestor 祖先下标（较小）
 * @param int   $iDesc     后代下标（较大，可为付款人下标）
 * @return bool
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

/**
 * 级差基数：结算日内，路径下级 childId **以下团队**的担保扣费（type=13）有效保费之和。
 * **不含** childId 本人产生的 type=13（特邀对总管拿级差时，基数为总管之下级保费总和，不含总管自己）。
 * 下级通过 parent_tree 含 `,childId,` 或 parentid=childId 识别（仍不含 f.uid=childId）；半保单价按 amount*0.5 计入。
 * 调试：每次执行会把 SQL 与 SUM 结果追加写入 APP_PATH/logs/temp1.txt。
 *
 * @param int    $childId        路径下级会员 id（级差公式中的「下级」根）
 * @param string $yesterdayStart 统计区间起
 * @param string $yesterdayEnd   统计区间止
 * @return float
 */
function premiumRebateSumSubtreePremiumBase($childId, $yesterdayStart, $yesterdayEnd)
{
    global $GLOBALS;
    $childId = (int) $childId;
    if ($childId <= 0) {
        return 0.0;
    }
    $sql = "SELECT COALESCE(SUM(CASE WHEN f.have_need_return = '1' THEN f.amount * 0.5 ELSE f.amount END), 0) AS s
        FROM caipiao_fuddetail f
        INNER JOIN caipiao_member m ON f.uid = m.id
        WHERE f.type = 13
        AND f.create_time >= '{$yesterdayStart}' AND f.create_time <= '{$yesterdayEnd}'
        AND (
            m.parentid = {$childId}
            OR CONCAT(',', TRIM(BOTH ',' FROM IFNULL(m.parent_tree,'')), ',') LIKE '%,{$childId},%'
        )";

    // 单条 SQL 追查：追加到 APP_PATH/logs/temp1.txt（上线排查完可删本段）
    $sqlTraceFile = APP_PATH . '/logs/temp1.txt';
    $sqlTraceBlock = '======== ' . date('Y-m-d H:i:s') . " premiumRebateSumSubtreePremiumBase childId={$childId} {$yesterdayStart} ~ {$yesterdayEnd}\n"
        . $sql . "\n";
    file_put_contents($sqlTraceFile, $sqlTraceBlock, FILE_APPEND | LOCK_EX);

    $row = $GLOBALS['db']->getRow($sql);
    $sVal = ($row && isset($row['s'])) ? (string) $row['s'] : '(no row)';
    file_put_contents($sqlTraceFile, 'SUM(s)=' . $sVal . "\n\n", FILE_APPEND | LOCK_EX);

    if (!$row || !isset($row['s'])) {
        return 0.0;
    }
    return (float) $row['s'];
}

/**
 * 计算某一上级在本单上是否应得级差及金额（团队基数按日汇总，与 premium_rebate.php 同源）。
 *
 * 条件摘要：上级在链上位于付款人之上；hop≤PREMIUM_REBATE_MAX_DIRECT_HOPS；整段直推；
 * 路径下一级与上级平级或 pro_id≤2 则无级差；否则 commission = 团队基数 × 30% × (rateP − rateC)。
 *
 * @param int    $parentId       当前上级会员 id
 * @param array  $p              上级会员行（含 pro_id、username 等）
 * @param array  $levelRate      职级比例表
 * @param int[]  $chainIds       根→…→付款人
 * @param int    $buyerId        付款人 id
 * @param string $yesterdayStart 级差基数统计区间起
 * @param string $yesterdayEnd   级差基数统计区间止
 * @return array|null 成功可发时含 commission、rate_p、rate_c、diff、child_id、base_volume、skip_reason 等；链上找不到上级/下级返回 null
 */
function premiumRebateComputeDifferentialAggregated($parentId, array $p, array $levelRate, array $chainIds, $buyerId, $yesterdayStart, $yesterdayEnd)
{
    $parentId = (int) $parentId;
    $buyerId = (int) $buyerId;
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
        return array(
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => 0.0,
            'diff' => 0.0,
            'child_id' => 0,
            'child_username' => '',
            'child_pro_title' => '',
            'base_volume' => 0.0,
            'skip_reason' => '超过五级直推（hop=' . $hops . '）',
        );
    }

    if (!premiumRebateIsDirectChainSegment($chainIds, $iParent, $iBuyer)) {
        return array(
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => 0.0,
            'diff' => 0.0,
            'child_id' => 0,
            'child_username' => '',
            'child_pro_title' => '',
            'base_volume' => 0.0,
            'skip_reason' => '非直推链（级差仅直推）',
        );
    }

    $iChild = $iParent + 1;
    $childId = (int) $chainIds[$iChild];
    $childRow = getParentUserInfo($childId);
    if (!$childRow) {
        return null;
    }

    if ((int) $childRow['pro_id'] === (int) $p['pro_id']) {
        return array(
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => premiumRebateLevelRateValue($childRow['pro_id'], $levelRate),
            'diff' => 0.0,
            'child_id' => $childId,
            'child_username' => isset($childRow['username']) ? (string) $childRow['username'] : '',
            'child_pro_title' => isset($childRow['pro_title']) ? (string) $childRow['pro_title'] : '',
            'base_volume' => 0.0,
            'skip_reason' => '路径下级与上级平级，级差为0',
        );
    }

    // 路径下级为初学者/初学专员：不参与级差（不能用 rateC=0 否则 diff 被放大）
    if ((int) $childRow['pro_id'] <= 2) {
        return array(
            'commission' => 0.0,
            'rate_p' => premiumRebateLevelRateValue($p['pro_id'], $levelRate),
            'rate_c' => 0.0,
            'diff' => 0.0,
            'child_id' => $childId,
            'child_username' => isset($childRow['username']) ? (string) $childRow['username'] : '',
            'child_pro_title' => isset($childRow['pro_title']) ? (string) $childRow['pro_title'] : '',
            'base_volume' => 0.0,
            'skip_reason' => '路径下级为初学者/初学专员(pro_id<=2)，无级差',
        );
    }

    $rateP = premiumRebateLevelRateValue($p['pro_id'], $levelRate);
    $rateC = premiumRebateLevelRateValue($childRow['pro_id'], $levelRate);
    $diff = max(0.0, $rateP - $rateC);
    if ($diff <= 0) {
        return array(
            'commission' => 0.0,
            'rate_p' => $rateP,
            'rate_c' => $rateC,
            'diff' => $diff,
            'child_id' => $childId,
            'child_username' => isset($childRow['username']) ? (string) $childRow['username'] : '',
            'child_pro_title' => isset($childRow['pro_title']) ? (string) $childRow['pro_title'] : '',
            'base_volume' => 0.0,
            'skip_reason' => '级差比例差为0',
        );
    }

    $base = premiumRebateSumSubtreePremiumBase($childId, $yesterdayStart, $yesterdayEnd);
    $commission = $base * 0.30 * $diff;

    return array(
        'commission' => $commission,
        'rate_p' => $rateP,
        'rate_c' => $rateC,
        'diff' => $diff,
        'child_id' => $childId,
        'child_username' => isset($childRow['username']) ? (string) $childRow['username'] : '',
        'child_pro_title' => isset($childRow['pro_title']) ? (string) $childRow['pro_title'] : '',
        'base_volume' => $base,
        'skip_reason' => '',
    );
}

/**
 * 越级判断：在 parent_tree 链路上，从 $cur（通常为付款人）到 $target（当前上级）之间（不含两端），
 * 是否存在任一会员的 pro_id 严格大于 $targetProId（当前上级的职级）。
 * 为 true 时表示该上级本单不应再拿级差/且主流程应停止向更根遍历。
 *
 * @param int         $cur          链上靠叶一端 id（如付款人）
 * @param int         $target       链上靠根一端 id（当前考察的上级）
 * @param int         $targetProId  上级职级 pro_id
 * @param string|null $parentTree   含完整链路的字符串，须同时包含 cur、target；默认用 cur 的 parent_tree
 * @return bool
 */
function hasBiggerDownlineBetween($cur, $target, $targetProId, $parentTree = null)
{
    $cur = (int) $cur;
    $target = (int) $target;
    $targetProId = (int) $targetProId;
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

    $ids = array_map('intval', array_values(array_filter(explode(',', (string) $parentTree), function ($v) {
        return trim((string) $v) !== '';
    })));

    $iCur = array_search($cur, $ids, true);
    $iTarget = array_search($target, $ids, true);
    if ($iCur === false || $iTarget === false || $iTarget >= $iCur) {
        return false;
    }

    $between = array_slice($ids, $iTarget + 1, $iCur - $iTarget - 1);
    foreach ($between as $mid) {
        if ($mid <= 0) {
            continue;
        }
        $m = getParentUserInfo($mid);
        if ($m && isset($m['pro_id']) && (int) $m['pro_id'] > $targetProId) {
            return true;
        }
    }
    return false;
}
