<?php

/**
 * 定时任务程序 - 每5分钟获取游戏记录
 * 
 * 功能：
 * 1. 调用外部API获取游戏订单记录
 * 2. 将数据插入或更新到 casino_gamerecord 表
 * 3. 根据 bet_id 判断记录是否存在，存在则更新，不存在则插入
 * 
 * 时间范围：
 * - 当前时间往前推10分钟到往前推5分钟
 * - 例如：现在是 2026-02-05 00:15:00，则查询 2026-02-05 00:05:00 到 2026-02-05 00:10:00
 * 
 * 使用方法：
 * 在 crontab 中添加（每5分钟执行一次）：
 * 0,5,10,15,20,25,30,35,40,45,50,55 * * * * /usr/bin/php /path/to/application/console/game_record.php >> /path/to/logs/game_record.log 2>&1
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

// 初始化 Redis 连接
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

/**
 * 写入按日期切分的扣费日志，如：deduct_03_20.log
 *
 * @param string $log
 */
function writeDeductLog($log)
{
    $deductLogDir = '/www/wwwroot/i.kytech.me/logs/crontab';
    if (!is_dir($deductLogDir)) {
        @mkdir($deductLogDir, 0755, true);
    }
    $deductLogFile = $deductLogDir . '/deduct_' . date('m_d') . '.log';
    file_put_contents($deductLogFile, $log, FILE_APPEND);
}

// 加载服务类
if (!class_exists('casinoService', false)) {
    require_once APP_PATH . '/application/services/casinoService.php';
}

// 计算时间范围：当前时间往前推10分钟到往前推5分钟
$now = time();
$endTime = $now - 5 * 60; // 往前推5分钟
$startTime = $now - 10 * 60; // 往前推10分钟
// $startTime =strtotime('2026-03-01 00:00:00');
// $endTime =strtotime('2026-03-02 00:10:00');
$startTimeStr = date('Y-m-d H:i:s', $startTime);
$endTimeStr = date('Y-m-d H:i:s', $endTime);

echo "[" . date('Y-m-d H:i:s') . "] 开始获取游戏记录，时间范围: {$startTimeStr} 到 {$endTimeStr}\n";

$totalSuccessCount = 0;
$totalFailCount = 0;
$totalInsertCount = 0;
$totalSkipCount = 0; // 已存在跳过的记录数

try {
    $page = 1;
    $limit = 500;
    $hasMore = true;

    // 分页获取数据
    while ($hasMore) {
        try {
            // 构建请求参数（不传platform，让API返回所有平台的数据）
            $requestData = [
                'start_time' => $startTimeStr,
                'end_time' => $endTimeStr,
                'page' => $page,
                'limit' => $limit
            ];

            echo "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页，请求参数: " . json_encode($requestData) . "\n";

            // 调用API获取游戏记录
            $result = casinoService::postJson('api/bbin/dice/orders', $requestData);

            // 将原始游戏记录写入日志文件 /logs/games/ 按日期保存
            $gamesLogDir = APP_PATH . '/logs/games';
            if (!is_dir($gamesLogDir)) {
                @mkdir($gamesLogDir, 0755, true);
            }
            $gamesLogFile = $gamesLogDir . '/' . date('Y-m-d') . '.log';
            $logLine = "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页，游戏记录原始数据: " . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n";
            file_put_contents($gamesLogFile, $logLine, FILE_APPEND | LOCK_EX);

            // 检查响应
            if (!isset($result['code']) || $result['code'] != 200) {
                $errorMsg = isset($result['message']) ? $result['message'] : 'API返回错误';
                echo "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页 API调用失败: {$errorMsg}\n";
                echo "[" . date('Y-m-d H:i:s') . "] API返回结果: " . json_encode($result) . "\n";
                $totalFailCount++;
                break;
            }

            // 获取数据
            $data = isset($result['data']['data']) ? $result['data']['data'] : [];

            // 按下注时间 bet_time 重排（越早的记录排在前面）
            if (!empty($data) && is_array($data)) {
                usort($data, function ($a, $b) {
                    $timeA = isset($a['bet_time']) ? strtotime($a['bet_time']) : 0;
                    $timeB = isset($b['bet_time']) ? strtotime($b['bet_time']) : 0;
                    if ($timeA == $timeB) {
                        return 0;
                    }
                    return ($timeA < $timeB) ? -1 : 1; // 升序：越早的在前面
                });
            }
            $currentPage = isset($result['data']['current_page']) ? $result['data']['current_page'] : $page;
            $lastPage = isset($result['data']['last_page']) ? $result['data']['last_page'] : 1;
            $total = isset($result['data']['total']) ? $result['data']['total'] : 0;

            echo "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页，获取到 " . count($data) . " 条记录，共 {$total} 条\n";

            if (empty($data)) {
                echo "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页没有数据，结束处理\n";
                $hasMore = false;
                break;
            }
            // print_r($data);
            // exit;
            // 处理每条记录
            foreach ($data as $record) {
                try {
                    // 检查 bet_id 是否存在
                    $betId = isset($record['bet_id']) ? $record['bet_id'] : '';
                    if (empty($betId)) {
                        echo "[" . date('Y-m-d H:i:s') . "] 记录缺少 bet_id，跳过: " . json_encode($record) . "\n";
                        continue;
                    }

                    // 查询是否已存在
                    $checkSql = "SELECT id FROM casino_gamerecord WHERE bet_id = '" . $betId  . "' LIMIT 1";
                    $existing = $GLOBALS['db']->getRow($checkSql);

                    // 如果 bet_id 已存在，跳过不插入
                    if ($existing) {
                        $totalSkipCount++;
                        continue;
                    }

                    // 从记录中获取platform_type，如果没有则使用默认值
                    $platformType = isset($record['platform_type']) ? $record['platform_type'] : 'BBIN';

                    // 获取游戏平台的用户名和用户ID
                    $gameUsername = isset($record['username']) ? $record['username'] : '';
                    $gameUserId = isset($record['user_id']) ? intval($record['user_id']) : 0;

                    // 通过 username 查找 caipiao_member 表中的 id（平台用户ID）
                    $platformUserId = 0;
                    if (!empty($gameUsername)) {
                        $userSql = "SELECT id FROM caipiao_member WHERE username = '" . $GLOBALS['db']->escape_string($gameUsername) . "' LIMIT 1";
                        $platformUser = $GLOBALS['db']->getRow($userSql);


                        if ($platformUser && isset($platformUser['id'])) {
                            // 找到平台用户，使用平台用户ID
                            $platformUserId = intval($platformUser['id']);
                        } else {
                            // 未找到平台用户，使用游戏平台的 user_id 加负号标识
                            if ($gameUserId > 0) {
                                $platformUserId = -$gameUserId;
                                echo "[" . date('Y-m-d H:i:s') . "] 未找到用户名为 '{$gameUsername}' 的平台用户，使用游戏平台 user_id: -{$gameUserId}，bet_id: {$betId}\n";
                            } else {
                                echo "[" . date('Y-m-d H:i:s') . "] 未找到用户名为 '{$gameUsername}' 的平台用户，且游戏平台 user_id 无效，跳过该记录，bet_id: {$betId}\n";
                                continue;
                            }
                        }
                    } else {
                        // 如果 username 为空，使用游戏平台的 user_id 加负号
                        if ($gameUserId > 0) {
                            $platformUserId = -$gameUserId;
                            echo "[" . date('Y-m-d H:i:s') . "] 记录缺少 username，使用游戏平台 user_id: -{$gameUserId}，bet_id: {$betId}\n";
                        } else {
                            echo "[" . date('Y-m-d H:i:s') . "] 记录缺少 username 且游戏平台 user_id 无效，跳过该记录，bet_id: {$betId}\n";
                            continue;
                        }
                    }

                    // 准备数据（使用数组格式，方便后续处理）
                    $recordData = [
                        'user_id' => $platformUserId, // 平台用户ID（正数）或游戏平台用户ID加负号（负数）
                        'username' => $gameUsername,
                        'bet_id' => $betId,
                        'bet_time' => isset($record['bet_time']) ? $record['bet_time'] : null,
                        'platform_type' => $platformType,
                        'game_type' => isset($record['game_type']) ? intval($record['game_type']) : 1,
                        'game_code' => isset($record['game_code']) ? $record['game_code'] : null,
                        'bet_amount' => isset($record['bet_amount']) ? floatval($record['bet_amount']) : 0,
                        'valid_amount' => isset($record['valid_amount']) ? floatval($record['valid_amount']) : 0,
                        'win_loss' => isset($record['win_loss']) ? floatval($record['win_loss']) : 0,
                        'is_back' => isset($record['is_back']) ? intval($record['is_back']) : 0,
                        'status' => isset($record['status']) ? intval($record['status']) : 1,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ];

                    // 插入新记录（bet_id 不存在时才执行到这里）
                    $insertResult = $GLOBALS['db']->insert('casino_gamerecord', $recordData);
                    if ($insertResult) {

                        //插入新记录时，，做判断
                        //如果用户有正在进行的订单，，进行判断，是否要扣除保费
                        $sql = "SELECT *  FROM orders WHERE username = '" . $GLOBALS['db']->escape_string($gameUsername) . "' AND status = 1 LIMIT 1";
                        $order = $GLOBALS['db']->getRow($sql);

                        if ($order) {
                            //有正在进行的订单，进行判断，是否要扣除保费 是否合规则 
                            $sql = "SELECT id, betting1, betting2, betting3, betting4, betting5 FROM products WHERE id = " . intval($order['product_id']) . " AND status = 1 LIMIT 1";
                            $product = $GLOBALS['db']->getRow($sql);

                            if ($product) {
                                //产品存在，进行判断，是否要扣除保费 是否合规则 

                                // 1. 查找最后一次担保服务费扣除的时间（type=13，且order_id对应当前订单）
                                $sql = "SELECT oddtime FROM caipiao_fuddetail WHERE uid = (SELECT id FROM caipiao_member WHERE username = '" . $GLOBALS['db']->escape_string($gameUsername) . "' LIMIT 1) AND type = 13 AND order_id = " . intval($order['id']) . " ORDER BY oddtime DESC LIMIT 1";
                                $lastPremiumDeduct = $GLOBALS['db']->getRow($sql);

                                // 2. 获取投注记录的时间
                                $betTime = isset($record['bet_time']) ? strtotime($record['bet_time']) : 0;

                                // 3. 如果找到了担保服务费扣除记录，且投注时间在扣除时间之后，才开始计算
                                $shouldCalculate = false;
                                if ($lastPremiumDeduct && isset($lastPremiumDeduct['oddtime'])) {
                                    $premiumDeductTime = intval($lastPremiumDeduct['oddtime']);
                                    if ($betTime > 0 && $betTime > $premiumDeductTime) {
                                        $shouldCalculate = true;
                                        $log = "[" . date('Y-m-d H:i:s') . "] 投注记录在担保服务费扣除之后，开始计算，bet_id: {$betId}，投注时间: " . date('Y-m-d H:i:s', $betTime) . "，扣除时间: " . date('Y-m-d H:i:s', $premiumDeductTime) . "\n";
                                        writeDeductLog($log);
                                    } else {
                                        $log = "[" . date('Y-m-d H:i:s') . "] 投注记录在担保服务费扣除之前，跳过计算，bet_id: {$betId}，投注时间: " . ($betTime > 0 ? date('Y-m-d H:i:s', $betTime) : 'N/A') . "，扣除时间: " . date('Y-m-d H:i:s', $premiumDeductTime) . "\n";
                                        writeDeductLog($log);
                                    }
                                } else {
                                    // 如果没有找到担保服务费扣除记录，记录日志但不计算
                                    $log = "[" . date('Y-m-d H:i:s') . "] 未找到担保服务费扣除记录，跳过计算，bet_id: {$betId}\n";
                                    writeDeductLog($log);
                                }

                                if (!$shouldCalculate) {
                                    // 不满足计算条件，跳过后续处理
                                    $totalInsertCount++;
                                    $totalSuccessCount++;
                                    continue;
                                }

                                // 使用 Redis 计算当前是第几注
                                // Redis key: order_betting_number:{order_id}
                                $redisKey = 'order_betting_number:' . intval($order['id']);

                                // 从 Redis 获取当前注数（不自增，只读取当前值）
                                $cur_number = 0;
                                if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                    $storedNumber = $GLOBALS['redis']->get($redisKey);
                                    if ($storedNumber !== false && is_numeric($storedNumber)) {
                                        $cur_number = intval($storedNumber);
                                    } else {
                                        // 如果 Redis 中没有记录，说明是第一注
                                        $cur_number = 1;
                                        // 初始化 Redis 值为 1，设置过期时间为 1 天（86400 秒）
                                        $GLOBALS['redis']->setex($redisKey, 86400, '1');
                                        $log = "[" . date('Y-m-d H:i:s') . "] 初始化 Redis 注数为 1，订单 {$order['id']}，bet_id: {$betId}\n";
                                        writeDeductLog($log);
                                    }
                                } else {
                                    // 如果 Redis 不可用，默认从第1注开始
                                    $cur_number = 1;
                                    $log = "[" . date('Y-m-d H:i:s') . "] Redis 不可用，默认从第1注开始，bet_id: {$betId}\n";
                                    writeDeductLog($log);
                                }

                                // 判断有没有中奖：如果任意一注中奖，则结束本次承保；前4注中奖返还一半保费，第5注中奖不返还保费；
                                // 若5注均未中奖，同样结束本次承保并触发理赔机制（理赔由其他流程处理）
                                //取得全部保费
                                $allPrice = 0;
                                $tmp1 = explode('|', $product['betting1']);
                                $tmp2 = explode('|', $product['betting2']);
                                $tmp3 = explode('|', $product['betting3']);
                                $tmp4 = explode('|', $product['betting4']);
                                $tmp5 = explode('|', $product['betting5']);
                                $allPrice = $tmp5[2]; //$tmp1[2] + $tmp2[2] + $tmp3[2] + $tmp4[2] + $tmp5[2];

                                // cur_number 表示“本轮当前是第几注”，首注为 1；每参与承保计算的一注结束后，都会将 Redis 计数 +1
                                $orderFinished = false; // 本次处理是否已使订单结束（包括自动续保或订单完结）

                                if ($cur_number <= 5) {
                                    // 根据当前注数确定要判断的 betting 字段
                                    // cur_number = 1 时，判断 betting1（第1注）
                                    // cur_number = 2 时，判断 betting2（第2注）
                                    // cur_number = 3 时，判断 betting3（第3注）
                                    // cur_number = 4 时，判断 betting4（第4注）
                                    // cur_number = 5 时，判断 betting5（第5注）
                                    $nextBettingNumber = $cur_number;
                                    $bettingField = 'betting' . $nextBettingNumber;

                                    // 检查产品是否有对应的 betting 字段
                                    if (isset($product[$bettingField]) && !empty($product[$bettingField])) {
                                        $tmp_bet = $product[$bettingField];
                                        // betting字段格式：用 | 分隔， 这里是 "注数｜获得|保费|下注金额"
                                        $bet = explode('|', $tmp_bet);

                                        // 获取该注的下注金额（betting字段的第一个值）
                                        $expectedBetAmount = isset($bet[3]) ? floatval($bet[3]) : 0;
                                        $actualBetAmount = floatval($record['bet_amount']) * 10; //因为缩小10倍，所以要放大回原来



                                        // 判断是否中奖（win_loss > 0 表示中奖）
                                        $isWin = floatval($record['win_loss']) > 0;

                                        // 只有中奖且下注金额对应时，才处理中奖逻辑
                                        if ($isWin && ($actualBetAmount == $expectedBetAmount)) {
                                            // 判断是第几注
                                            // 若前4注未中奖，第5注中奖，则不返还保费
                                            // 前4注中奖，则返还一半保费

                                            $refundAmount = 0;
                                            if ($nextBettingNumber < 5) {
                                                // 前4注中奖，返还一半保费
                                                $refundAmount = $allPrice / 2;
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第{$nextBettingNumber}注中奖（前4注），下注金额匹配，返还一半保费，bet_id: {$betId}，下注金额: {$actualBetAmount}，预期金额: {$expectedBetAmount}\n";
                                                writeDeductLog($log);
                                            } else {
                                                // 第5注中奖，不返还保费
                                                $refundAmount = 0;
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第5注中奖，下注金额匹配，但不返还保费，bet_id: {$betId}，下注金额: {$actualBetAmount}，预期金额: {$expectedBetAmount}\n";
                                                writeDeductLog($log);
                                            }

                                            // 无论是否返还保费，都要结束订单

                                            //扣除保费 用户表 balance 字段 减去 保费 $bet[2] 
                                            //加入账变表， 类型为 下注扣除保费 
                                            try {
                                                // 1. 获取用户信息（包括余额、parentid、proxy等）
                                                $userSql = "SELECT id, username, balance, parentid, proxy FROM caipiao_member WHERE username = '" . $GLOBALS['db']->escape_string($gameUsername) . "' LIMIT 1";
                                                $userInfo = $GLOBALS['db']->getRow($userSql);

                                                if ($userInfo && isset($userInfo['id'])) {
                                                    $userId = intval($userInfo['id']);
                                                    $deduct_amount = isset($bet[2]) ? floatval($bet[2]) : 0; // 保费金额
                                                    $currentBalance = floatval($userInfo['balance']);

                                                    // 2. 计算扣除后的余额（如果有返还）
                                                    $amountBefore = $currentBalance;
                                                    $amountAfter = $currentBalance + $refundAmount;

                                                    // 3. 如果有返还保费，才插入账变记录和增加余额
                                                    if ($refundAmount > 0) {
                                                        // 生成账变单号
                                                        $trano = date('YmdHis') . $userId . rand(10000, 99999);
                                                        $refundCreateTime = date('Y-m-d H:i:s');

                                                        // 插入账变明细表
                                                        $fuddetailData = array(
                                                            'trano' => $trano,
                                                            'uid' => $userId,
                                                            'username' => $gameUsername,
                                                            'parentid' => isset($userInfo['parentid']) ? intval($userInfo['parentid']) : 0,
                                                            'proxy' => isset($userInfo['proxy']) ? $GLOBALS['db']->escape_string($userInfo['proxy']) : '',
                                                            'type' => 15, // 15 中奖返还保费
                                                            'typename' => '中奖返还保费',
                                                            'amount' => $refundAmount,
                                                            'amountbefor' => $amountBefore,
                                                            'amountafter' => $amountAfter,
                                                            'dama' => 0.00,
                                                            'oddtime' => time(),
                                                            'remark' => '游戏中奖返还保费（第' . $nextBettingNumber . '注），订单号：' . $order['id'] . '，bet_id：' . $betId,
                                                            'change' => 1, // 收入 
                                                            'desc' => '游戏中奖返还保费（第' . $nextBettingNumber . '注），订单号：' . $order['id'] . '，bet_id：' . $betId,
                                                            'isnb' => 0,
                                                            'remark1' => '中奖返还保费',
                                                            'remark2' => '中奖返还保费',
                                                            'is_recharge' => 0,
                                                            'is_dama' => 0,
                                                            'is_upgrade' => 0,
                                                            'is_withdraw' => 0,
                                                            'order_id' => intval($order['id']),
                                                            'product_id' => $order['product_id'],
                                                            'create_time' => $refundCreateTime,
                                                        );

                                                        $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);

                                                        if ($fuddetailId) {
                                                            // 增加用户余额
                                                            $updateSql = "UPDATE caipiao_member SET balance = balance + " . $refundAmount . " WHERE id = " . $userId;
                                                            $updateResult = $GLOBALS['db']->query($updateSql);

                                                            if (!$updateResult) {
                                                                $log = "[" . date('Y-m-d H:i:s') . "] 增加用户余额失败，用户：{$gameUsername}，bet_id：{$betId}\n";
                                                                writeDeductLog($log);
                                                            }

                                                            // 将该返还前最新一条保费扣除(type=13)标记为已返还 have_need_return=1
                                                            $latestDeductSql = "SELECT id
                                                                FROM caipiao_fuddetail
                                                                WHERE uid = {$userId}
                                                                AND order_id = " . intval($order['id']) . "
                                                                AND type = 13
                                                                AND create_time < '" . $GLOBALS['db']->escape_string($refundCreateTime) . "'
                                                                ORDER BY create_time DESC, id DESC
                                                                LIMIT 1";
                                                            $latestDeduct = $GLOBALS['db']->getRow($latestDeductSql);
                                                            if ($latestDeduct && isset($latestDeduct['id'])) {
                                                                $deductId = intval($latestDeduct['id']);
                                                                $markReturnSql = "UPDATE caipiao_fuddetail SET have_need_return = 1 WHERE id = {$deductId} LIMIT 1";
                                                                $markReturnRet = $GLOBALS['db']->query($markReturnSql);
                                                                if (!$markReturnRet) {
                                                                    $log = "[" . date('Y-m-d H:i:s') . "] 标记保费扣除返还失败，deduct_id：{$deductId}，用户：{$gameUsername}，bet_id：{$betId}\n";
                                                                    writeDeductLog($log);
                                                                }
                                                            } else {
                                                                $log = "[" . date('Y-m-d H:i:s') . "] 未找到可标记的保费扣除记录(type=13)，用户：{$gameUsername}，bet_id：{$betId}\n";
                                                                writeDeductLog($log);
                                                            }
                                                        } else {
                                                            $log = "[" . date('Y-m-d H:i:s') . "] 插入账变记录失败，用户：{$gameUsername}，bet_id：{$betId}\n";
                                                            writeDeductLog($log);
                                                        }
                                                        //同时修改
                                                    }

                                                    // 无论是否返还保费，都要结束订单----新状态，暂停订单 
                                                    // 插入扣除记录到 casino_game_deduct 表
                                                    $deductData = array(
                                                        'user_id' => $userId,
                                                        'username' => $gameUsername,
                                                        'order_id' => intval($order['id']),
                                                        'bet_id' => $betId,
                                                        'deduct_amount' => $deduct_amount,
                                                        'product_id' => $order['product_id'],
                                                        'which_number' => $nextBettingNumber, // 当前注数
                                                        'status' => 1,
                                                        'bet_amount' => $record['bet_amount'],
                                                    );
                                                    $GLOBALS['db']->insert('casino_game_deduct', $deductData);

                                                    // 结束订单
                                                    if ($order['auto_renewal'] == '1') {
                                                        //自动续保，，，， 
                                                        $log = "[" . date('Y-m-d H:i:s') . "] 自动续保，，，， 不修改 保费，bet_id: {$betId}\n";
                                                        writeDeductLog($log);
                                                        $remarkText = $refundAmount > 0 ? '中奖结束订单，返还一半保费，自动续保' : '第5注中奖结束订单，不返还保费，自动续保';
                                                        $orderUpdateSql = "UPDATE orders SET status = 0, remark1='中奖结束本轮保单', remark2 = '" . $GLOBALS['db']->escape_string($remarkText) . "' WHERE id = " . intval($order['id']) . " AND status = 1";

                                                        $GLOBALS['db']->query($orderUpdateSql);

                                                        // 自动续保时，重置 Redis 注数为 1（下次续保从第1注开始）
                                                        if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                                            $GLOBALS['redis']->setex($redisKey, 604800, '1');
                                                            $log = "[" . date('Y-m-d H:i:s') . "] 自动续保，重置 Redis 注数为 1，订单 {$order['id']}，bet_id: {$betId}\n";
                                                            writeDeductLog($log);
                                                        }

                                                        //同时加入 订单变动表
                                                        $historyInfo = $refundAmount > 0 ? '中奖结束订单，返还一半保费，自动续保' : '第5注中奖结束订单，不返还保费，自动续保';
                                                        $orderChangeHistoryData = array(
                                                            'order_id' => intval($order['id']),
                                                            'user_id' => $userId,
                                                            'username' => $gameUsername,
                                                            'info' => $historyInfo,
                                                            'type' => 'order'
                                                        );
                                                        $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);
                                                        $log = "[" . date('Y-m-d H:i:s') . "] 自动续保，，，， 加入订单变动表，info 为 '中奖结束订单，返还一半保费，自动续保'，bet_id: {$betId}\n";
                                                        writeDeductLog($log);
                                                    } else {
                                                        // 将订单状态改为完成（2），结束本次承保
                                                        $remarkText = $refundAmount > 0 ? '中奖结束订单，返还一半保费' : '第5注中奖结束订单，不返还保费';
                                                        $orderUpdateSql = "UPDATE orders SET status = 2, remark1='中奖但没有续保选项，终结保单', remark2 = '" . $GLOBALS['db']->escape_string($remarkText) . "' WHERE id = " . intval($order['id']) . " AND status = 1";

                                                        $GLOBALS['db']->query($orderUpdateSql);

                                                        // 订单完成时，清除 Redis 中的注数记录
                                                        if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                                            $GLOBALS['redis']->del($redisKey);
                                                            $log = "[" . date('Y-m-d H:i:s') . "] 订单完成，清除 Redis 注数记录，订单 {$order['id']}，bet_id: {$betId}\n";
                                                            writeDeductLog($log);
                                                        }

                                                        //同时加入 订单变动表 
                                                        $historyInfo = $refundAmount > 0 ? '中奖结束订单，返还一半保费，订单完结' : '第5注中奖结束订单，不返还保费，订单完结';
                                                        $orderChangeHistoryData = array(
                                                            'order_id' => intval($order['id']),
                                                            'user_id' => $userId,
                                                            'username' => $gameUsername,
                                                            'info' => $historyInfo,
                                                            'type' => 'winning'
                                                        );
                                                        $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);
                                                        $log = "[" . date('Y-m-d H:i:s') . "] 中奖结束订单，加入订单变动表，info 为 '{$historyInfo}'，bet_id: {$betId}\n";
                                                        writeDeductLog($log);
                                                    }
                                                    // 本次中奖已使当前承保轮结束（自动续保或订单完结）
                                                    $orderFinished = true;

                                                    $log = "[" . date('Y-m-d H:i:s') . "] 中奖处理成功（第{$nextBettingNumber}注），用户：{$gameUsername}，返还金额：{$refundAmount}，订单号：{$order['id']}，bet_id：{$betId}\n";
                                                    writeDeductLog($log);
                                                } else {
                                                    $log = "[" . date('Y-m-d H:i:s') . "] 未找到用户信息，用户名：{$gameUsername}，bet_id：{$betId}\n";
                                                    writeDeductLog($log);
                                                }
                                            } catch (Exception $e) {
                                                $log = "[" . date('Y-m-d H:i:s') . "] 保费异常：{$e->getMessage()}，bet_id：{$betId}\n";
                                                writeDeductLog($log);
                                            }
                                        } else if ($actualBetAmount != $expectedBetAmount) {
                                            //如果没有中奖，，但金额不匹配，，，，一样处理。结束订单 
                                            $log = "[" . date('Y-m-d H:i:s') . "] 第{$nextBettingNumber}注下注金额不匹配（实际：{$actualBetAmount}，预期：{$expectedBetAmount}），结束订单，bet_id: {$betId}\n";
                                            writeDeductLog($log);
                                            // 结束订单 - 判断是自动续保还是订单完结
                                            if ($order['auto_renewal'] == '1') {
                                                //自动续保
                                                $orderUpdateSql = "UPDATE orders SET status = 0, remark1='未按照套餐规定配置金额，不在受保范围内。本轮保单终止。', remark2 = '' WHERE id = " . intval($order['id']) . " AND status = 1";
                                                $GLOBALS['db']->query($orderUpdateSql);
                                                //加入订单变动表
                                                $orderChangeHistoryData = array(
                                                    'order_id' => intval($order['id']),
                                                    'user_id' => $order['user_id'],
                                                    'username' => $gameUsername,
                                                    'info' => "第{$cur_number}注下注金额不匹配，结束订单，允许自动续保",
                                                    'type' => 'error'
                                                );
                                                $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);
                                            
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第{$cur_number}注下注金额不匹配，结束订单，允许自动续保，bet_id: {$betId}\n";
                                                writeDeductLog($log);
                                            } else {
                                                //订单完结
                                                $orderUpdateSql = "UPDATE orders SET status = 2, remark1='未按照套餐规定配置金额，不在受保范围内，没有选择续保， 终结保单', remark2 = '没有允许自动续保，订单绝对完结' WHERE id = " . intval($order['id']) . " AND status = 1";
                                                $GLOBALS['db']->query($orderUpdateSql);
                                                //加入订单变动表
                                                $orderChangeHistoryData = array(
                                                    'order_id' => intval($order['id']),
                                                    'user_id' => $order['user_id'],
                                                    'username' => $gameUsername,
                                                    'info' => "第{$nextBettingNumber}注下注金额不匹配，结束订单，订单完结"
                                                );
                                                $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第{$nextBettingNumber}注下注金额不匹配，结束订单，订单完结，bet_id: {$betId}\n";
                                                writeDeductLog($log);
                                            }


                                             // 清除 Redis 中的注数记录
                                            if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                                $GLOBALS['redis']->del($redisKey);
                                                $log = "[" . date('Y-m-d H:i:s') . "] 订单完结，清除 Redis 注数记录，订单 {$order['id']}，bet_id: {$betId}\n";
                                                writeDeductLog($log);
                                            }
                                        } else {
                                            // 走到这里即“金额匹配但未中奖”
                                            if (!$isWin && $nextBettingNumber == 5) {
                                                // 第5注未中奖：结束订单/自动续保，并标记待理赔
                                                if ($order['auto_renewal'] == '1') {
                                                    $orderUpdateSql = "UPDATE orders SET status = 0, remark1='5注未中奖，结束本轮保单', Pending_claim = 1, remark2 = '5注未中奖，结束本轮承保，允许自动续保' WHERE id = " . intval($order['id']) . " AND status = 1";
                                                } else {
                                                    $orderUpdateSql = "UPDATE orders SET status = 2, remark1='5注未中奖，没有选择续保， 终结保单', Pending_claim = 1, remark2 = '5注未中奖，订单完结，等待理赔' WHERE id = " . intval($order['id']) . " AND status = 1";
                                                }
                                                $GLOBALS['db']->query($orderUpdateSql);

                                                $historyInfo = '第5注未中奖，结束本轮承保，等待理赔';
                                                $orderChangeHistoryData = array(
                                                    'order_id' => intval($order['id']),
                                                    'user_id' => $order['user_id'],
                                                    'username' => $gameUsername,
                                                    'info' => $historyInfo,
                                                    'type' => 'finish'
                                                );
                                                $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);

                                                if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                                    $GLOBALS['redis']->del($redisKey);
                                                }
                                                $orderFinished = true;
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第5注未中奖，结束本轮承保并标记 Pending_claim=1，订单 {$order['id']}，bet_id: {$betId}\n";
                                            } else {
                                                $log = "[" . date('Y-m-d H:i:s') . "] 第{$nextBettingNumber}注未中奖且金额匹配，继续下一注，bet_id: {$betId}\n";
                                            }
                                            writeDeductLog($log);
                                        }
                                    } else {
                                        $log = "[" . date('Y-m-d H:i:s') . "] 产品没有配置第{$nextBettingNumber}注（{$bettingField}），跳过，bet_id: {$betId}\n";
                                        writeDeductLog($log);
                                    }

                                    // 若本次处理后订单仍处于进行中（未中奖或只是普通未中），则推进注数到下一注
                                    if (!$orderFinished && isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                        $nextNumber = $GLOBALS['redis']->incr($redisKey);
                                        // 重新设置过期时间为 1 天（86400 秒）
                                        $GLOBALS['redis']->expire($redisKey, 86400);
                                        $log = "[" . date('Y-m-d H:i:s') . "] 使用 INCR 更新 Redis 注数：订单 {$order['id']}，当前注数：{$cur_number}，下一注数：{$nextNumber}，bet_id: {$betId}\n";
                                        writeDeductLog($log);
                                    }
                                } elseif ($cur_number > 5) {
                                    //超过5注，，，，不扣除保费 完成，不管了
                                    $log = "[" . date('Y-m-d H:i:s') . "] 超过5注（当前注数：{$cur_number}），不扣除保费，bet_id: {$betId}\n";
                                    writeDeductLog($log);
                                    // 修改状态：自动续保则回到未确认(0)，否则改为完结(2)
                                    if (!empty($order['auto_renewal'])) {
                                        // 自动续保：本次中奖结束当前承保轮次，订单可继续后续承保
                                        $orderUpdateSql = "UPDATE orders SET status = 0,Pending_claim = 1, remark2 = '中奖结束本轮承保，允许订单自动续保' WHERE id = " . intval($order['id']) . " AND status = 1";
                                    } else {
                                        // 非自动续保：中奖后订单整体完结
                                        $orderUpdateSql = "UPDATE orders SET status = 2, Pending_claim = 1, remark2 = '没有允许自动续保，订单绝对完结' WHERE id = " . intval($order['id']) . " AND status = 1";
                                    }
                                    $GLOBALS['db']->query($orderUpdateSql);

                                    //加入订单变动表
                                    $orderChangeHistoryData = array(
                                        'order_id' => intval($order['id']),
                                        'user_id' => $order['user_id'],
                                        'username' => $gameUsername,
                                        'info' => '超过5注，结束本轮承保，等待理赔',
                                        'type' => 'finish'
                                    );
                                    $GLOBALS['db']->insert('order_change_history', $orderChangeHistoryData);
                                    $log = "[" . date('Y-m-d H:i:s') . "] 超过5注，结束本轮承保，等待理赔，加入订单变动表，bet_id: {$betId}\n";
                                    writeDeductLog($log);
                                    // 清除 Redis 中的注数记录
                                    if (isset($GLOBALS['redis']) && $GLOBALS['redis'] instanceof Redis) {
                                        $GLOBALS['redis']->del($redisKey);
                                        $log = "[" . date('Y-m-d H:i:s') . "] 超过5注，清除 Redis 注数记录，订单 {$order['id']}，bet_id: {$betId}\n";
                                        writeDeductLog($log);
                                    }

                                    $log = "[" . date('Y-m-d H:i:s') . "] 订单完结，bet_id: {$betId}\n";
                                    writeDeductLog($log);
                                }
                            } else {
                                //写入日志，以后查询
                                $log = "[" . date('Y-m-d H:i:s') . "] 产品不存在，跳过该记录，bet_id: {$betId}\n";
                                file_put_contents('product_not_found.log', $log, FILE_APPEND);
                            }
                        }
                        $totalInsertCount++;
                        $totalSuccessCount++;
                    } else {
                        echo "[" . date('Y-m-d H:i:s') . "] 插入记录失败，bet_id: {$betId}\n";
                        $totalFailCount++;
                    }
                } catch (Exception $e) {
                    echo "[" . date('Y-m-d H:i:s') . "] 处理单条记录失败: " . $e->getMessage() . "\n";
                    $totalFailCount++;
                }
            }

            // 检查是否还有下一页
            if ($currentPage >= $lastPage) {
                $hasMore = false;
            } else {
                $page++;
            }
        } catch (Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] 第 {$page} 页处理失败: " . $e->getMessage() . "\n";
            $totalFailCount++;
            $hasMore = false;
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] 处理完成: 成功 {$totalSuccessCount} 条，失败 {$totalFailCount} 条，新增 {$totalInsertCount} 条，跳过 {$totalSkipCount} 条（已存在）\n";
} catch (Exception $e) {
    echo "[" . date('Y-m-d H:i:s') . "] 执行出错: " . $e->getMessage() . "\n";
    exit(1);
}

exit(0);
