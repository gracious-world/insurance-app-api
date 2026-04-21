<?php

/**
 * 平级返佣（与 premium_rebate-04-11.php 中「平级另处理」对接）
 *
 * 规则：若会员 A 当日用于计算的累计收入 R（从「当日已落库」的 type=1/34 起步；本脚本内新产生的
 *       type=33 会按链路从深到浅逐级并入中间节点，再上给直属上级），
 *       且直属上级 P 与 A 职级相同（pro_id 相同且 >2），则 P 获得 R×10%，记 type=33。
 *       仅看直属关系（parentid）。这样：下级先吃到深层下级的平级后，上级再吃该下级的 10%。
 * 越级：A 与 P 之间（不含两端）存在 pro_id > P.pro_id 的成员则不发（与保费脚本一致用 >）。
 *
 * 须在保费结算写入 edc 之后执行；统计日默认与保费一致用「昨日」，见下方 $settleDay。
 *
 * crontab 示例：11 0 * * * php .../daily_recommend.php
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

$logDir = APP_PATH . '/logs/daily_recommend';
if (!is_dir($logDir)) {
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/' . date('Y-m-d') . '.log';

// 与保费日结对齐：昨日；若要与旧版「当天」一致可改为 date('Y-m-d')
$settleDay = date('Y-m-d');
$dayStart = $settleDay . ' 00:00:00';
$dayEnd = $settleDay . ' 23:59:59';

$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行平级返佣（统计日 {$settleDay}）\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行平级返佣（统计日 {$settleDay}）\n", FILE_APPEND | LOCK_EX);

try {
    $GLOBALS['db']->startTransaction();

    // 当日「基础」实发只取 type=1、34（保费/极差脚本已入账）。本批 type=33 不在库中预先汇总，
    // 通过 rolling 从深到浅逐级并入，避免同一脚本内「下级的下级平级」未计入就结算上一级。
    $sqlBase = "SELECT user_id, SUM(amount) AS total_amount
        FROM edc_point_record
        WHERE create_time >= '{$dayStart}' AND create_time <= '{$dayEnd}'
        AND type IN (1, 34)
        GROUP BY user_id";

    echo $sqlBase . "\n";
    file_put_contents($logFile, '当日 type IN (1,34) 基础汇总 SQL：' . $sqlBase . "\n\n", FILE_APPEND | LOCK_EX);

    $baseRows = $GLOBALS['db']->getAll($sqlBase);
    $rolling = [];
    if (!empty($baseRows)) {
        foreach ($baseRows as $br) {
            $uid = (int) $br['user_id'];
            $rolling[$uid] = (float) $br['total_amount'];
        }
    }

    $sqlEdges = "SELECT m.id AS child_id, m.parentid AS parent_id, m.username AS child_username, m.parent_tree,
            m.pro_id AS child_pro_id, m.pro_title AS child_pro_title,
            p.username AS parent_username, p.pro_id AS parent_pro_id, p.pro_title AS parent_pro_title
        FROM caipiao_member AS m
        INNER JOIN caipiao_member AS p ON p.id = m.parentid
        WHERE m.pro_id > 2 AND p.pro_id > 2 AND m.pro_id = p.pro_id";

    $edgeRows = $GLOBALS['db']->getAll($sqlEdges);
    $candidates = [];
    if (!empty($edgeRows)) {
        foreach ($edgeRows as $er) {
            $childId = (int) $er['child_id'];
            $parentId = (int) $er['parent_id'];
            if ($childId <= 0 || $parentId <= 0) {
                continue;
            }

            $fullTree = trim((string) $er['parent_tree'], ',') !== ''
                ? $er['parent_tree'] . ',' . $childId
                : (string) $childId;

            if (hasBiggerDownlineBetween($childId, $parentId, (int) $er['parent_pro_id'], $fullTree)) {
                $msg = '越级拦截(平级)：用户 ' . $childId . ' 到直属上级 ' . $parentId . ' 链上存在更高职级，跳过';
                echo $msg . "\n";
                file_put_contents($logFile, $msg . "\n", FILE_APPEND | LOCK_EX);
                continue;
            }

            $depth = dailyRecommendDepthFromParentTree((string) $er['parent_tree']);
            $candidates[] = array(
                'child_id' => $childId,
                'parent_id' => $parentId,
                'depth' => $depth,
                'child_username' => $er['child_username'],
                'parent_username' => $er['parent_username'],
                'child_pro_title' => $er['child_pro_title'],
                'parent_pro_title' => $er['parent_pro_title'],
            );
        }
    }

    if (empty($candidates)) {
        $msg = '无直属平级候选（或全部越级拦截），跳过平级返佣';
        echo $msg . "\n";
        file_put_contents($logFile, $msg . "\n", FILE_APPEND | LOCK_EX);
        $GLOBALS['db']->commit();
        exit(0);
    }

    usort($candidates, function ($a, $b) {
        return $b['depth'] <=> $a['depth'];
    });

    $totalSuccess = 0;
    $totalFailed = 0;

    foreach ($candidates as $cand) {
        $childId = (int) $cand['child_id'];
        $parentId = (int) $cand['parent_id'];

        $premiumTotal = isset($rolling[$childId]) ? (float) $rolling[$childId] : 0.0;
        if ($premiumTotal <= 0) {
            continue;
        }

        $commission = round($premiumTotal * 0.10, 4);
        if ($commission <= 0) {
            continue;
        }

        $parent = dailyRecommendGetMember($parentId);
        if (!$parent) {
            continue;
        }

        $parentEdcBefore = isset($parent['edc_point']) ? floatval($parent['edc_point']) : 0;
        $parentEdcAfter = $parentEdcBefore + $commission;
        $GLOBALS['db']->query("UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . $parentId);

        $ex1 = '【平级返佣】上级：' . $parent['username'] . ' ID：' . $parentId . ' 职位：' . $parent['pro_title']
            . ' 来自直属下级：' . $cand['child_username'] . ' ID：' . $childId
            . ' 下级当日累计 R（1/34 基础+本脚本已并入的平级）：' . $premiumTotal . ' 10%返佣：' . $commission
            . ' 统计日：' . $settleDay . PHP_EOL;

        $ins = $GLOBALS['db']->insert('edc_point_record', array(
            'user_id' => $parentId,
            'username' => $parent['username'],
            'amount' => $commission,
            'type' => 33,
            'create_time' => date('Y-m-d H:i:s'),
            'ex1' => $ex1,
        ));

        if (!$ins) {
            $totalFailed++;
            $msg = '平级返佣写入失败：上级ID ' . $parentId . ' 下级ID ' . $childId;
            echo $msg . "\n";
            file_put_contents($logFile, $msg . "\n", FILE_APPEND | LOCK_EX);
            continue;
        }

        if (!isset($rolling[$parentId])) {
            $rolling[$parentId] = 0.0;
        }
        $rolling[$parentId] += $commission;

        $totalSuccess++;
        $msg = "平级返佣成功：上级ID {$parentId} {$parent['username']} +{$commission} ，下级ID {$childId} 累计 R={$premiumTotal}";
        echo $msg . "\n";
        file_put_contents($logFile, $msg . "\n", FILE_APPEND | LOCK_EX);
    }

    $GLOBALS['db']->commit();
    $endMsg = "平级返佣结束：成功 {$totalSuccess} 笔，失败 {$totalFailed} 笔";
    echo $endMsg . "\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] {$endMsg}\n", FILE_APPEND | LOCK_EX);
} catch (Exception $e) {
    if (isset($GLOBALS['db'])) {
        $GLOBALS['db']->rollBack();
    }
    $errorMsg = '程序执行失败: ' . $e->getMessage();
    echo "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n", FILE_APPEND | LOCK_EX);
    exit(1);
}

exit(0);

/**
 * 读取会员（无刷屏日志）
 */
function dailyRecommendGetMember($userId)
{
    global $GLOBALS;
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    $sql = "SELECT id,parentid,parent_tree,pro_id,pro_title,edc_point,username FROM caipiao_member WHERE id = {$userId} ";
    return $GLOBALS['db']->getRow($sql);
}

/**
 * 与 premium_rebate.php 一致：cur→target 之间（不含两端）是否存在 pro_id > targetProId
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
        $row = dailyRecommendGetMember($cur);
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
        $m = dailyRecommendGetMember($mid);
        if ($m && isset($m['pro_id']) && (int) $m['pro_id'] > $targetProId) {
            return true;
        }
    }
    return false;
}

/**
 * 链上任一点在网体中的深度（parent_tree 中逗号分段数量，越大越靠近叶子区团队末端）。
 * 用于同一结算日内按「子结点更深优先」处理平级边，保证下层先产生并入 rolling，再上溯。
 */
function dailyRecommendDepthFromParentTree($parentTree)
{
    $parts = array_values(array_filter(explode(',', (string) $parentTree), function ($v) {
        return trim((string) $v) !== '';
    }));
    return count($parts);
}
