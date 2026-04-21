<?php
/**
 * 定时任务程序 - 用户注册同步
 * 
 * 功能：
 * 1. 定时查询用户表 casino_account，如果 status = 0，则调用外部API注册用户
 * 2. 注册成功后，将 status 改为 2
 * 
 * 使用方法：
 * 在 crontab 中添加：
 * * * * * * /usr/bin/php /path/to/application/console/casino_user.php >> /path/to/logs/casino_user.log 2>&1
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

// 加载服务类
if (!class_exists('casinoService', false)) {
    require_once APP_PATH . '/application/services/casinoService.php';
}

/**
 * 写入用户同步日志（按日期分文件）
 *
 * @param string $msg
 */
function writeUserSyncLog($msg)
{
    $logDir = APP_PATH . '/logs/users';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $logFile = $logDir . '/' . date('Y-m-d') . '.log';
    $line = "[" . date('Y-m-d H:i:s') . "] " . $msg . "\n";
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

// 查询需要注册的用户（status = 0）
try {
    $sql = "SELECT * FROM casino_account WHERE status = 0 ORDER BY id ASC LIMIT 100";
    $users = $GLOBALS['db']->getAll($sql);
    
    if (empty($users)) {
        echo "[" . date('Y-m-d H:i:s') . "] 没有需要注册的用户\n";
        writeUserSyncLog('没有需要注册的用户');
        exit(0);
    }
    
    echo "[" . date('Y-m-d H:i:s') . "] 找到 " . count($users) . " 个需要注册的用户\n";
    writeUserSyncLog("找到 " . count($users) . " 个需要注册的用户");
    
    $successCount = 0;
    $failCount = 0;
    
    foreach ($users as $user) {
        $userId = $user['id'];
        $username =  $user['casino_username'];
        $realname = isset($user['realname']) ? $user['realname'] : '';
        $password = isset($user['password']) ? $user['password'] : '';
        $paypassword = isset($user['paypwd']) ? $user['paypwd'] : '';
        $inviteCode = isset($user['invite_code']) ? $user['invite_code'] : 'PROMO1';
        
        // 验证必要字段
        if (empty($username) || empty($realname) || empty($password) || empty($paypassword)) {
            echo "[" . date('Y-m-d H:i:s') . "] 用户 ID {$userId} ({$username}): 数据不完整，跳过\n";
            writeUserSyncLog("用户 ID {$userId} ({$username}): 数据不完整，跳过");
            // $updateSql = "UPDATE casino_account SET status = 3 WHERE id = " . intval($userId);
            // $GLOBALS['db']->query($updateSql);
            $failCount++;
            continue;
        }
        
        // 调用注册接口
        try {
            echo "[" . date('Y-m-d H:i:s') . "] 开始注册用户 ID {$userId} ({$username})...\n";
            writeUserSyncLog("开始调用注册接口，用户 ID {$userId} ({$username})");
            
            $result = casinoService::register(
                $username,
                $realname,
                $password,
                $paypassword,
                $inviteCode,
                '' // authorization token（如果需要，可以从配置获取）
            );
            
            // 注册成功，更新状态为 2
            $updateSql = "UPDATE casino_account SET status = 2 WHERE id = " . intval($userId);
            $GLOBALS['db']->query($updateSql);
            
            echo "[" . date('Y-m-d H:i:s') . "] 用户 ID {$userId} ({$username}) 注册成功\n";
            $inviteCodeLog = isset($result['data']['invite_code']) ? $result['data']['invite_code'] : '';
            writeUserSyncLog("注册接口调用成功，用户 ID {$userId} ({$username})，invite_code={$inviteCodeLog}");
            $successCount++;
            //修改 邀请码
            $invite_code = $result['data']['invite_code'];
            $updateSql = "UPDATE casino_account SET code = '{$invite_code}' WHERE id = " . intval($userId);
            $GLOBALS['db']->query($updateSql);

            $sql2 = "update caipiao_member set invite='{$invite_code}' where username='".$user['username']."'";
            $GLOBALS['db']->query($sql2);
        } catch (Exception $e) {
            // 注册失败，记录错误但不更新状态（保持 status = 0，下次重试）
            echo "[" . date('Y-m-d H:i:s') . "] 用户 ID {$userId} ({$username}) 注册失败: " . $e->getMessage() . "\n";
            writeUserSyncLog("注册接口调用失败，用户 ID {$userId} ({$username})，错误：" . $e->getMessage());
            $failCount++;
            $updateSql = "UPDATE casino_account SET status = 3,result='{$e->getMessage()}' WHERE id = " . intval($userId);
            $GLOBALS['db']->query($updateSql);


        }
    }
    
    echo "[" . date('Y-m-d H:i:s') . "] 处理完成: 成功 {$successCount} 个，失败 {$failCount} 个\n";
    writeUserSyncLog("处理完成: 成功 {$successCount} 个，失败 {$failCount} 个");
    
} catch (Exception $e) {
    echo "[" . date('Y-m-d H:i:s') . "] 执行出错: " . $e->getMessage() . "\n";
    writeUserSyncLog("程序执行出错: " . $e->getMessage());
    exit(1);
}

exit(0);
