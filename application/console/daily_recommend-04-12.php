<?php

/**
 * 每日推荐奖励结算程序 - 每天 00:10 执行
 * 
 * 功能：
 * 1. 结算每日推荐奖励
 * 
 * 业务规则：
 
 * 
 * 使用方法：
 * 在 crontab 中添加（每天 00:10 执行），在 保费结算程序 之后 返。
 **** 这里主要是平级返佣
 */

// 定义常量
define('IN_PRJ', true);

// 获取项目根目录
$appPath = dirname(dirname(__DIR__));
define('APP_PATH', $appPath);

// 加载初始化文件
Yaf_Loader::import(APP_PATH . '/application/init.php');

// 创建 Yaf 应用实例（用于加载配置和 Bootstrap）
$app = new Yaf_Application(APP_PATH . "/conf/application.ini", 'develop');
$app->bootstrap();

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

// 日志：logs/daily_recommend/YYYY-MM-DD.log
$logDir = APP_PATH . '/logs/daily_recommend';
if (!is_dir($logDir)) {
    if (!mkdir($logDir, 0755, true)) {
        echo "[" . date('Y-m-d H:i:s') . "] 警告：无法创建日志目录 {$logDir}，将使用当前目录\n";
        $logDir = __DIR__;
    }
}
$logFile = $logDir . '/' . date('Y-m-d') . '.log';

$startTime = date('Y-m-d H:i:s');
echo "[" . $startTime . "] 开始执行每日团队返佣结算程序\n";
file_put_contents($logFile, "[" . $startTime . "] 开始执行每日团队返佣结算程序\n", FILE_APPEND | LOCK_EX);


//思路1 
//根据产生的 利润订单  ，得到用户和用户ID，
//根据这些用户ID，遍历给他们上级 返团队利润  ,
// 如果上级没有订购等级，跳过当前上级，继续找更上级
// 如果上级等级低于当前用户，结束整条上级链


try {

    $sql = "SELECT sum(amount) as total_amount,user_id,username  FROM `edc_point_record` WHERE create_time >='" . date('Y-m-d 00:00:00') . "' and create_time <='" . date('Y-m-d 23:59:59') . "' and type=1  GROUP by user_id ";
    echo $sql;
    file_put_contents($logFile, '取得产生积分记录的 SQL：' . $sql . PHP_EOL . "\n" . PHP_EOL . "\n", FILE_APPEND | LOCK_EX);

    $all = $GLOBALS['db']->getAll($sql);

    foreach ($all as $k => $v) {
        $ids[$v['user_id']] = $v['total_amount'];
        $keys[] = $v['user_id'];
    }


    $msg = " @@@@@ 产生的积分记录：" . print_r($ids, true) . PHP_EOL . "\n" . PHP_EOL . "\n";
    echo $msg;
    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);



    $keys = implode(',', $keys);

    //根据产生利润订单的 用户ID，遍历给他们上级 返团队利润  ,
    $sql = "SELECT  m.id as user_id,m.username,m.pro_id,m.pro_title,  m.parentid,m.parent_tree,o.product_id   FROM `caipiao_member` as m left join orders as o on m.id = o.user_id WHERE m.id IN (" . $keys . ")";

    $msg = '操取得产生利润订单的 SQL ' . $sql . PHP_EOL . "\n" . PHP_EOL . "\n";
    echo $msg;
    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
    $all2 = $GLOBALS['db']->getAll($sql);


    foreach ($all2 as $k => $v) {
        $parentid = $v['parentid'];
        $parent_tree = $v['parent_tree'];
        $parent_tree = explode(',', $parent_tree);
        // parent_tree 一般为 root,...,直属上级；从当前往根走 = 直属上级在前
        $parent_tree = array_values(array_filter($parent_tree, function ($v3) {
            return trim((string)$v3) !== '';
        }));


        //隐藏 -  不再用链式比较 
        $parent_tree = array_map('intval', $parent_tree);
        $parent_tree = array_reverse($parent_tree);

        // // 链式比较：从第二个上级起，若当前上级的 product_id 大于链上紧邻下一级（更靠近当前用户）的 product_id，则整链停止
        // $prev_chain_pid = intval($v['product_id']);
        // $is_first_ancestor = true;

        // foreach ($parent_tree as $k2 =>$v2) {
        //     $parent_id = $v2;
        //     //给它 所有上级 返佣
        //     //:遇到 职位比它低的，结束整条上级链
        //     //:遇到 没有职位等级的，跳过当前上级，继续找更上级
        //     $parent_user_info = $GLOBALS['db']->getRow("SELECT * FROM orders WHERE user_id = ".$parent_id);
        //     if(!$parent_user_info){
        //         //没有订单，跳过
        //         continue;
        //     }
        //     $pid = intval($parent_user_info['product_id']);

        //     if (!$is_first_ancestor && $pid > $prev_chain_pid) {
        //         $msg = "链条中间上级职位高于链上下一级，结束整条上级链：父用户ID：{$parent_id} ，上级职位：{$pid} ，链上下一级职位：{$prev_chain_pid}";
        //         echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
        //         file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
        //         break;
        //     }

        //     if($pid < intval($v['product_id'])){
        //         //职位比它低的，结束整条上级链
        //         $msg = "职位比它低的，结束整条上级链：父用户ID：{$parent_id} ，职位等级：{$pid} ，当前用户职位等级：{$v['product_id']}";
        //         echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
        //         file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
        //         break;
        //     } 

        //     if($pid > intval($v['product_id'])){
        //         //职位比它高的，跳过当前上级，继续找更上级
        //         $msg = "职位比它高的，跳过当前上级，继续找更上级：父用户ID：{$parent_id} ，职位等级：{$pid} ，当前用户职位等级：{$v['product_id']}";
        //         echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
        //         file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);
        //         $prev_chain_pid = $pid;
        //         $is_first_ancestor = false;
        //         continue;
        //     } 

        //     $prev_chain_pid = $pid;
        //     $is_first_ancestor = false;

        //     //返佣
        //     $commission = $ids[$v['user_id']] * 0.10;// 之前用的是父ID 的 
        //     $GLOBALS['db']->insert('edc_point_record', array(
        //         'user_id' => $parent_id,
        //         'username' => $parent_user_info['username'],
        //         'amount' => $commission,
        //         'type' => 33,//平级团队返佣
        //         'create_time' => date('Y-m-d H:i:s')
        //     ));
        //     //写入日志
        //     $msg = "返佣成功：返给上级用户ID：{$parent_id} ，返佣金额：{$commission} ，团队利润：{$ids[$parent_id]}，来自用户ID：{$v['user_id']} ，当前用户职位等级：{$v['product_id']}";
        //     echo "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
        //     file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL."\n", FILE_APPEND | LOCK_EX);



        // } 

        foreach ($parent_tree as $k2 => $v2) {
            //遇到和他平级的就返 团队 10%
            $p = getParentUserInfo($v2);
            if ($p && $p['pro_id'] > 2) {
                //遇到和他平级的就返 团队 10%
                $user = getParentUserInfo($v['user_id']);

                if ($p['pro_id'] == $user['pro_id']) {

                    // //更新EDC 积分
                    // $parentEdcBefore = isset($p['edc_point']) ? floatval($p['edc_point']) : 0;
                    // $parentEdcAfter = $parentEdcBefore + $commission;
                    // $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($p['id']);
                    // $updateResult = $GLOBALS['db']->query($updateSql);

                    // $commission = $ids[$v['user_id']] * 0.10;


                    // $ex1 = $msg = '遇到和他平级的就返 团队 10%：'.$p['username'].'  ID：'.$p['id'].' 职位 ：'.$p['pro_title'].' 来自用户：'.$v['username'].'  ID：'.$v['user_id'].' 职位 ：'.$v['pro_title'].'  上级职位：'.$p['pro_title'].' 团队利润：'.$ids[$v['user_id']].' 返佣金额：'.$commission. PHP_EOL  ;


                    // $GLOBALS['db']->insert('edc_point_record', array(
                    //     'user_id' => $p['id'],
                    //     'username' => $p['username'],
                    //     'amount' => $commission,
                    //     'type' => 33,//平级团队返佣
                    //     'create_time' => date('Y-m-d H:i:s'),
                    //     'ex1' =>   $ex1
                    // ));

                    // $msg = "平级 - 返佣成功：返给上级用户ID：{$p['id']} ，返佣金额：{$commission} ，团队利润：{$ids[$p['id']]}，来自用户ID：{$v['user_id']} ，当前用户职位等级：{$v['pro_title']}";
                    // echo $msg;
                    // file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    //  break;
                    // 命中拦截：当前用户到该平级上级之间，若存在更高等级下级，则跳过当前平级候选
                    if (hasBiggerDownlineBetween($v['user_id'], $p['id'], (int)$p['pro_id'], $v['parent_tree'] . ',' . $v['user_id'])) {
                        $msg = '命中拦截(平级)：当前用户 ' . $v['user_id'] . ' 到候选平级上级 ' . $p['id'] .
                            ' 之间存在更高等级下级，跳过当前上级返平级佣金' . PHP_EOL;
                        echo $msg;
                        file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                        continue;
                    }

                    // 先算佣金，再更新EDC
                    $commission = $ids[$v['user_id']] * 0.10;

                    $parentEdcBefore = isset($p['edc_point']) ? floatval($p['edc_point']) : 0;
                    $parentEdcAfter = $parentEdcBefore + $commission;
                    $updateSql = "UPDATE caipiao_member SET edc_point = " . $parentEdcAfter . " WHERE id = " . intval($p['id']);
                    $updateResult = $GLOBALS['db']->query($updateSql);

                    $ex1 = $msg = '遇到和他平级的就返 团队 10%：' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] .
                        ' 来自用户：' . $v['username'] . '  ID：' . $v['user_id'] . ' 职位 ：' . $v['pro_title'] .
                        '  上级职位：' . $p['pro_title'] . ' 团队利润：' . $ids[$v['user_id']] . ' 返佣金额：' . $commission . PHP_EOL;

                    $GLOBALS['db']->insert('edc_point_record', array(
                        'user_id' => $p['id'],
                        'username' => $p['username'],
                        'amount' => $commission,
                        'type' => 33, //平级团队返佣
                        'create_time' => date('Y-m-d H:i:s'),
                        'ex1' => $ex1
                    ));

                    $msg = "平级 - 返佣成功：返给上级用户ID：{$p['id']} ，返佣金额：{$commission} ，团队利润：{$ids[$v['user_id']]}，来自用户ID：{$v['user_id']} ，当前用户职位等级：{$v['pro_title']}";
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                    break;
                } else {
                    $msg = '不是平级，跳过-上级： ' . $p['username'] . '  ID：' . $p['id'] . ' 职位 ：' . $p['pro_title'] . ' 用户：' . $v['username'] . '  ID：' . $v['user_id'] . ' 职位 ：' . $v['pro_title'] . '  上级职位：' . $p['pro_title'] . '' . PHP_EOL;
                    echo $msg;
                    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
                }
            }
        }
    }
} catch (Exception $e) {
    if (isset($GLOBALS['db'])) {
        $GLOBALS['db']->rollBack();
    }
    $errorMsg = "程序执行失败: " . $e->getMessage();
    echo "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $errorMsg . "\n", FILE_APPEND | LOCK_EX);
    exit(1);
}

exit(0);


//取得这个会员的v信息 
function getParentUserInfo($userId)
{
    global $GLOBALS;
    global $logFile;
    $sql = "SELECT id,parentid,parent_tree,pro_id,pro_title,edc_point,username FROM caipiao_member WHERE id = {$userId} ";
    $result = $GLOBALS['db']->getRow($sql);
    $msg = '取得会员信息：' . $sql . '  ' . print_r($result, true) . '  ' . PHP_EOL;
    echo $msg;
    file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
    return $result;
}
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
        if ($m && isset($m['pro_id']) && (int)$m['pro_id'] >= $targetProId) {
            return true;
        }
    }
    return false;
}
