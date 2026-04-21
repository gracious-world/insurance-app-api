<?php

/**
 * 
 * 
 * 2026-04-19 新加的  佣金计算程序  
 * 新层级保费返佣（按上级链固定比例，与 premium_rebate.php 职级规则不同）
 *
 * 规则：以当日「担保服务费」流水（caipiao_fuddetail type=13）为基数得到「保费佣金池」，
 * 再按购买者向上第 1～10 代上级，分别发放池子的 20%、10%、5%、2.5%…（约为上一档二分之一）。
 * 单笔上级返佣 = 池子 × 对应比例；若 &lt; 0.01 则不发。
 * 入账：caipiao_member.edc_point（业务称 FTP/EDC 积分）；流水：edc_point_record，type=35。
 *
 * 池子模式 NEW_COMMISSION_POOL_MODE：
 *   - full：池子 = 有效保费（have_need_return=1 时 amount 取半，与 premium_rebate 有效基数一致）
 *   - commission30：池子 = 有效保费 × 30%
 *
 * 去重：同一 fuddetail_id 仅处理一次（ex1 含 new_commission_fd:{id}|）。
 * 注意：若与 premium_rebate.php 同日同批数据都执行，会双重返佣，请业务择一。
 *
 * crontab 示例：15 0 * * * /usr/bin/php /path/to/application/console/new_commission.php >> /path/to/logs/new_commission_cron.log 2>&1
 */

define('IN_PRJ', true);

$appPath = dirname(dirname(__DIR__));
define('APP_PATH', $appPath);

Yaf_Loader::import(APP_PATH . '/application/init.php');

$app = new Yaf_Application(APP_PATH . '/conf/application.ini', 'develop');
$app->bootstrap();

if (!isset($GLOBALS['db'])) {
    $config = Yaf_Application::app()->getConfig();
    require_once APP_PATH . '/application/library/mysql.php';
    $dbConfig = [
        'host' => $config->database->config->m->host,
        'port' => isset($config->database->config->m->port) ? $config->database->config->m->port : '3306',
        'user' => $config->database->config->m->user,
        'pwd' => $config->database->config->m->pwd,
        'dbname' => $config->database->config->m->dbname,
    ];
    $GLOBALS['db'] = new mysql($dbConfig);
}

/** full | commission30 */
define('NEW_COMMISSION_POOL_MODE', 'full');

/** edc_point_record.type：新层级保费返佣；前端 edcpointrecord 可传 type=35 */
define('EDC_POINT_RECORD_TYPE_NEW_TIER_REBATE', 35);

$GLOBALS['newCommissionRates'] = [
    0.20,
    0.10,
    0.05,
    0.025,
    0.0125,
    0.0063,
    0.0031,
    0.0016,
    0.0008,
    0.0004,
];

$logDir = APP_PATH . '/logs/new_commission';
if (!is_dir($logDir)) {
    if (!@mkdir($logDir, 0755, true)) {
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/' . date('Y-m-d') . '.log';

$yesterday = date('Y-m-d', strtotime('-1 day'));
$yesterdayStart = $yesterday . ' 00:00:00';
$yesterdayEnd = $yesterday . ' 23:59:59';

$ts = date('Y-m-d H:i:s');
$msg = "[{$ts}] new_commission 开始，统计日 {$yesterday}\n";
echo $msg;
file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);

$sql = "SELECT f.id AS fuddetail_id, f.create_time,
        m.parentid, m.parent_tree, m.pro_id, m.pro_title, m.edc_point,
        f.uid AS user_id, m.username, f.order_id, f.product_id, f.have_need_return, f.amount
        FROM caipiao_fuddetail AS f
        LEFT JOIN caipiao_member AS m ON f.uid = m.id
        WHERE f.type = 13
        AND f.create_time >= '{$yesterdayStart}'
        AND f.create_time <= '{$yesterdayEnd}'";

$allRows = $GLOBALS['db']->getAll($sql);
if (!$allRows) {
    $allRows = [];
}

file_put_contents($logFile, "[{$ts}] 查询行数: " . count($allRows) . "\n", FILE_APPEND | LOCK_EX);

$totalPaid = 0.0;
$totalSkippedDup = 0;
$totalSkippedSmall = 0;
$totalSuccessLines = 0;

$GLOBALS['db']->startTransaction();

try {
    foreach ($allRows as $row) {
        $fdId = isset($row['fuddetail_id']) ? (int) $row['fuddetail_id'] : 0;
        if ($fdId <= 0) {
            continue;
        }

        $dupPattern = '%new_commission_fd:' . $fdId . '|%';
        $dupSql = "SELECT id FROM edc_point_record WHERE type = " . (int) EDC_POINT_RECORD_TYPE_NEW_TIER_REBATE
            . " AND ex1 LIKE '" . $GLOBALS['db']->escape_string($dupPattern) . "' LIMIT 1";
        $dup = $GLOBALS['db']->getRow($dupSql);
        if ($dup) {
            $totalSkippedDup++;
            continue;
        }

        $base = newCommissionEffectivePremium($row);
        if ($base <= 0) {
            continue;
        }

        if (NEW_COMMISSION_POOL_MODE === 'commission30') {
            $pool = round($base * 0.30, 4);
        } else {
            $pool = $base;
        }

        if ($pool <= 0) {
            continue;
        }

        $chain = newCommissionUplineChain($row['parent_tree'] ?? '');
        if (empty($chain)) {
            file_put_contents($logFile, "[{$ts}] fuddetail_id={$fdId} 无上级链\n", FILE_APPEND | LOCK_EX);
            continue;
        }

        foreach ($GLOBALS['newCommissionRates'] as $levelIdx => $rate) {
            if (!isset($chain[$levelIdx])) {
                break;
            }
            $parentId = (int) $chain[$levelIdx];
            if ($parentId <= 0) {
                continue;
            }

            $amount = round($pool * (float) $rate, 2);
            if ($amount < 0.01) {
                $totalSkippedSmall++;
                continue;
            }

            $p = newCommissionGetMember($parentId);
            if (!$p) {
                continue;
            }

            $parentEdcBefore = isset($p['edc_point']) ? (float) $p['edc_point'] : 0.0;
            $parentEdcAfter = $parentEdcBefore + $amount;

            $ok = $GLOBALS['db']->query(
                'UPDATE caipiao_member SET edc_point = ' . $parentEdcAfter
                . ' WHERE id = ' . $parentId
            );
            if (!$ok) {
                throw new RuntimeException('UPDATE caipiao_member edc_point 失败 parent_id=' . $parentId);
            }

            $levelHuman = $levelIdx + 1;
            $dupKey = 'new_commission_fd:' . $fdId . '|';
            $ex1 = $dupKey . '【新层级保费返佣】FTP/EDC积分 第' . $levelHuman . '级上级 '
                . round($rate * 100, 2) . '% 池子=' . $pool . ' 本次=' . $amount
                . ' order_id=' . (int) ($row['order_id'] ?? 0)
                . ' 购买者=' . ($row['username'] ?? '') . ' uid=' . (int) ($row['user_id'] ?? 0);

            $edcRecordId = $GLOBALS['db']->insert('edc_point_record', [
                'user_id' => $parentId,
                'username' => $p['username'],
                'amount' => $amount,
                'type' => (int) EDC_POINT_RECORD_TYPE_NEW_TIER_REBATE,
                'ex1' => $ex1,
                'create_time' => date('Y-m-d H:i:s'),
            ]);

            if ($edcRecordId === false) {
                throw new RuntimeException('insert edc_point_record 失败 fuddetail_id=' . $fdId);
            }

            $totalPaid += $amount;
            $totalSuccessLines++;
            file_put_contents(
                $logFile,
                "[{$ts}] fd={$fdId} L{$levelHuman} parent={$parentId} amt={$amount} edc {$parentEdcBefore}->{$parentEdcAfter}\n",
                FILE_APPEND | LOCK_EX
            );
        }
    }

    $GLOBALS['db']->commit();
} catch (Throwable $e) {
    $GLOBALS['db']->rollback();
    $err = '[ERROR] ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    echo $err;
    file_put_contents($logFile, $err, FILE_APPEND | LOCK_EX);
    exit(1);
}

$end = date('Y-m-d H:i:s');
$sum = "[{$end}] 完成 入账笔数={$totalSuccessLines} 合计积分={$totalPaid} 跳过重复fd={$totalSkippedDup} 跳过<0.01次数={$totalSkippedSmall}\n";
echo $sum;
file_put_contents($logFile, $sum, FILE_APPEND | LOCK_EX);

function newCommissionEffectivePremium(array $orderRow)
{
    $a = (float) ($orderRow['amount'] ?? 0);
    if (isset($orderRow['have_need_return']) && (string) $orderRow['have_need_return'] === '1') {
        return $a / 2.0;
    }
    return $a;
}

/** index0=直属上级，index1=上上一级… */
function newCommissionUplineChain($parentTree)
{
    $tmp = explode(',', (string) $parentTree);
    $tmp = array_values(array_filter($tmp, function ($v) {
        return trim((string) $v) !== '';
    }));
    $tmp = array_map('intval', $tmp);
    if (empty($tmp)) {
        return [];
    }
    return array_values(array_reverse($tmp));
}

function newCommissionGetMember($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    return $GLOBALS['db']->getRow('SELECT id, username, edc_point FROM caipiao_member WHERE id = ' . $userId . ' LIMIT 1');
}
