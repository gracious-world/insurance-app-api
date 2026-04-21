<?php

defined('IN_PRJ') or die('No permission resources.');

// 显式导入 user 模型（使用 require_once 确保文件被加载）
if (!class_exists('user', false)) {
    require_once APP_PATH . '/application/models/user.php';
}

// 显式导入 casinoService 服务类
if (!class_exists('casinoService', false)) {
    require_once APP_PATH . '/application/services/casinoService.php';
}

/**
 * 交易所前端 API 控制器
 * 处理 /api/index/ 下的所有接口
 * 使用 BaseAppController，响应格式为 {code, message, data}
 * 
 * Yaf 控制器命名规则：
 * - 文件路径：application/controllers/Api/Index.php
 * - 控制器名：Api_Index（目录名首字母大写_文件名首字母大写）
 * - 类名：IndexController（文件名首字母大写 + Controller）
 * - 完整类名：Api_IndexController
 */
class Api_IndexController extends BaseAppController
{

    public function init()
    {
        parent::init();
        // BaseAppController 已经处理了 JSON 响应和 CORS
    }

    /**
     * 首页
     */
    public function indexAction()
    {
        //ip 判断是否受限
        if ($ips = Configs::getIps()) {
            $ip = $_SERVER["REMOTE_ADDR"];
            foreach ($ips as $k => $v) {
                if ($v['ip_addr'] == $ip) {
                    return $this->appError('当前 IP 已经禁止访问', 403);
                }
            }
        }
    }

    /**
     * GET /api/index/initConfig
     * 获取初始化配置
     */
    public function initConfigAction()
    {
        $config = Configs::getConfigs(); // 使用 getConfigs() 方法（复数）

        // 使用 BaseAppController 的 appSuccess 方法，返回交易所前端格式
        // 返回: {"code": 200, "message": "success", "data": {...}}
        $feature =[];
        $sql ="SELECT id,title,description,status,sort FROM caipiao_activity  WHERE status = 1  and location='首页' ORDER BY sort ASC";
        $feature = $GLOBALS['db']->getAll($sql);
        $config['feature'] =$feature;
        return $this->appSuccess($config);
    }

    public function loginAction()
    {
        try {
            $username = $this->getJsonParam('username');
            $password = $this->getJsonParam('password');

            if (!$username || !$password) {
                return $this->appError('用户名和密码不能为空', 400);
            }

            $result = user::login($username, $password);

            // user::login() 如果失败会返回错误字符串，成功返回用户数据数组
            if (is_string($result)) {
                // 返回的是错误信息
                return $this->appError($result, 400);
            }

            // 设置在线状态到Redis，过期时间5分钟（300秒）
            if (isset($result['id']) && isset($GLOBALS['redis'])) {
                $onlineKey = 'online:' . $result['id'];
                $GLOBALS['redis']->setex($onlineKey, 300, '1');
            }

            // 返回成功，包含用户数据和 token
            return $this->appSuccess($result);
        } catch (Exception $e) {
            // 捕获任何异常，确保 CORS 头已设置
            return $this->appError('登录失败: ' . $e->getMessage(), 500);
        } catch (Error $e) {
            // 捕获 PHP 7+ 的错误
            return $this->appError('系统错误: ' . $e->getMessage(), 500);
        }
    }

    public function registerAction()
    {
        try {
            $username = $this->getJsonParam('username');
            $password = $this->getJsonParam('password');
            $area = $this->getJsonParam('area', '');
            $phone = $this->getJsonParam('phone', '');
            $smsCode = $this->getJsonParam('smsCode', '');
            $email = $this->getJsonParam('email', '');
            $inviteCode = $this->getJsonParam('inviteCode', '');

            if (!$username || !$password) {
                return $this->appError('用户名和密码不能为空', 400);
            }

            
            $username = is_string($username) ? trim($username) : '';
            $password = is_string($password) ? trim($password) : '';
            
            if (!$username || !$password) {
              return $this->appError('用户名和密码不能为空', 400);
            }
            
            // 用户名校验：6-15位，只能小写字母+数字，且不能纯数字
            if (!preg_match('/^[a-z0-9]{6,15}$/', $username)) {
              return $this->appError('用户名必须是6-15位的小写字母和数字组成', 400);
            }
            if (preg_match('/^\d+$/', $username)) {
              return $this->appError('用户名不能为纯数字', 400);
            }

            // 构建注册数据数组
            $registerData = array(
                'username' => $username,
                'password' => md5($password), // 密码需要 MD5 加密
                'proxy' => '0', //0普通 1代理
                'regtime' =>time(),
                'regip' => real_ip(),
                'logintime' => time(),
                'onlinetime' => time(),
            );

            // 添加可选字段
            if ($area) {
                $registerData['area'] = $area;
            }
            if ($phone) {
                $registerData['phone'] = $phone;
            }
            if ($email) {
                $registerData['email'] = $email;
            }
            if ($inviteCode) {
                //  $registerData['invite'] = $inviteCode;
                //按邀请码查询上级 
                $sql = "SELECT parent_tree,id,parentid FROM caipiao_member WHERE invite='" . $GLOBALS['db']->escape_string($inviteCode) . "' ";
                $row = $GLOBALS['db']->getRow($sql);
                if (!empty($row)) {
                    $registerData['parentid'] = $row['id'];
                    //更新父母树
                    $registerData['parent_tree'] = $row['parent_tree'] . ',' . $row['id'];
                } else {
                    return $this->appError('邀请码不存在', 400);
                }
            }
            //生成邀请码  --= 不再自动生成邀请码
            // $registerData['invite'] = date("d") . substr(uniqid(), -4) . rand(10, 99);
            // $registerData['regtime'] = time();
            // $registerData['regip'] = $_SERVER['REMOTE_ADDR'];
            // 调用注册方法
            $result = user::register($registerData,$password);

            // user::register() 如果失败会返回错误字符串，成功返回用户数据数组
            if (is_string($result)) {
                // 返回的是错误信息
                return $this->appError($result, 400);
            }

            // 设置在线状态到Redis，过期时间5分钟（300秒）
            if (isset($result['id']) && isset($GLOBALS['redis'])) {
                $onlineKey = 'online:' . $result['id'];
                $GLOBALS['redis']->setex($onlineKey, 300, '1');
            }

            // 返回成功，包含用户数据和 token
            return $this->appSuccess($result);
        } catch (Exception $e) {
            // 捕获任何异常，确保 CORS 头已设置
            return $this->appError('注册失败: ' . $e->getMessage(), 500);
        } catch (Error $e) {
            // 捕获 PHP 7+ 的错误
            return $this->appError('系统错误: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /api/index/testregister
     * 测试调用外部 API 注册接口
     * 接口地址：https://m.hhmial.com/api/register
     */
    public function testregisterAction()
    {
 
            // 测试数据
            $username = 'user001';
            $password = '12344321aa';
            $realname = '张三';
            $pid = 0;
            $paypassword = '12345678';
            $inviteCode = 'C6VSBA'; // zz5200

   
           $result = casinoService::register($username, $realname, $password, $paypassword, $inviteCode, '');
           print_r($result);
           die('fuck');


 
    }

    /**
     * POST /api/index/getUserInvites
     * 获取所有用户及其邀请码列表
     * 调用外部平台 API: https://m.hhmial.com/api/users/invites
     */
    public function getUserInvitesAction()
    {
        try {
            // 获取请求参数
            $page = $this->getJsonParam('page', 1);
            $limit = $this->getJsonParam('limit', 50);

            // 参数验证
            $page = (int)$page;
            $limit = (int)$limit;

            if ($page < 1) {
                $page = 1;
            }
            if ($limit < 1 || $limit > 100) {
                $limit = 50; // 限制每页最多100条
            }

            // 调用服务类获取邀请码列表
            $result = casinoService::getUserInvites($page, $limit);

            // 返回成功结果
            return $this->appSuccess($result['data'] ?? $result, $result['message'] ?? '获取成功');

        } catch (Exception $e) {
            return $this->appError('获取用户邀请码列表失败: ' . $e->getMessage(), 500);
        } catch (Error $e) {
            return $this->appError('系统错误: ' . $e->getMessage(), 500);
        }
    }

    
    /**
     * GET /api/app/testMongodb
     * 测试 MongoDB 连接
     */
    public function testMongodbAction()
    {
        $testResult = [
            'extension_loaded' => false,
            'config_loaded' => false,
            'connection_uri' => '',
            'connection_test' => false,
            'database_list' => [],
            'collection_test' => false,
            'collection_count' => 0,
            'error' => null
        ];

        try {
            // 1. 检查 MongoDB PHP 扩展是否已安装
            $testResult['extension_loaded'] = extension_loaded('mongodb');
            if (!$testResult['extension_loaded']) {
                return $this->appSuccess($testResult, 'MongoDB PHP 扩展未安装');
            }

            // 2. 检查配置是否加载
            $config = Yaf_Application::app()->getConfig();
            $mongodb_config = $config->mongodb;
            $testResult['config_loaded'] = !empty($mongodb_config);

            if (!$testResult['config_loaded']) {
                return $this->appSuccess($testResult, 'MongoDB 配置未加载');
            }

            // 3. 检查是否启用
            if (empty($mongodb_config['isopen']) || $mongodb_config['isopen'] == 0) {
                return $this->appSuccess($testResult, 'MongoDB 未启用（isopen = 0）');
            }

            // 4. 构建连接 URI
            $uri = 'mongodb://';
            if (!empty($mongodb_config['user']) && !empty($mongodb_config['pwd'])) {
                $uri .= urlencode($mongodb_config['user']) . ':' . urlencode($mongodb_config['pwd']) . '@';
            }
            $uri .= $mongodb_config['host'] . ':' . $mongodb_config['port'];

            $uriParams = [];
            if (!empty($mongodb_config['authSource'])) {
                $uriParams['authSource'] = $mongodb_config['authSource'];
            }
            if (!empty($mongodb_config['authMechanism'])) {
                $uriParams['authMechanism'] = $mongodb_config['authMechanism'];
            }
            if (!empty($uriParams)) {
                $uri .= '/?' . http_build_query($uriParams);
            }

            $testResult['connection_uri'] = str_replace($mongodb_config['pwd'], '***', $uri); // 隐藏密码

            // 5. 测试连接（使用 Composer 的 MongoDB 库）
            // 确保类已加载
            if (!class_exists('MongoDB\Client', true)) {
                throw new Exception('MongoDB\Client 类未找到，请运行 composer install 安装依赖');
            }
            $client = new \MongoDB\Client($uri);
            $testResult['connection_test'] = true;

            // 6. 尝试列出数据库（需要权限）
            try {
                $adminDb = $client->selectDatabase('admin');
                $result = $adminDb->command(['listDatabases' => 1]);
                $databases = $result->toArray()[0];
                if (isset($databases['databases'])) {
                    foreach ($databases['databases'] as $db) {
                        $testResult['database_list'][] = $db['name'];
                    }
                }
            } catch (Exception $e) {
                // 如果没有权限列出数据库，忽略错误
                $testResult['database_list'] = ['无权限列出数据库: ' . $e->getMessage()];
            }

            // 7. 测试查询集合（使用 Composer 的 MongoDB 库）
            $dbname = $mongodb_config['dbname'];
            $collectionName = 'market_kline_btcusdt';

            try {
                $database = $client->selectDatabase($dbname);
                $collection = $database->selectCollection($collectionName);

                // 测试查询
                $cursor = $collection->find([], ['limit' => 1]);
                $testResult['collection_test'] = true;

                // 统计集合文档数量
                $count = $collection->countDocuments([]);
                $testResult['collection_count'] = $count;
            } catch (Exception $e) {
                $testResult['collection_test'] = false;
                $testResult['error'] = '查询集合失败: ' . $e->getMessage();
            }

            // 8. 测试结果汇总
            $success = $testResult['extension_loaded']
                && $testResult['config_loaded']
                && $testResult['connection_test'];

            if ($success) {
                return $this->appSuccess($testResult, 'MongoDB 连接测试成功');
            } else {
                return $this->appSuccess($testResult, 'MongoDB 连接测试部分成功');
            }
        } catch (Exception $e) {
            $testResult['error'] = $e->getMessage();
            $testResult['error_file'] = $e->getFile();
            $testResult['error_line'] = $e->getLine();

            // 记录错误日志
            if (defined('LOG_FILE')) {
                $logMessage = date('Y-m-d H:i:s') . ' [MongoDB测试失败] ' . $e->getMessage() . PHP_EOL;
                @file_put_contents(LOG_FILE, $logMessage, FILE_APPEND | LOCK_EX);
            }

            return $this->appSuccess($testResult, 'MongoDB 连接测试失败');
        }
    }

    /**
     * 生成验证码图片
     * GET /api/index/createCaptcha
     * 返回验证码图片的 base64 编码和 token
     */
    public function createCaptchaAction()
    {
        // 检查 GD 库是否可用
        if (!function_exists('imagecreatetruecolor')) {
            return $this->appError('服务器不支持图片生成', 500);
        }

        // 生成随机验证码（4位数字）
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= rand(0, 9);
        }

        // 生成唯一 token
        $token = md5(uniqid(rand(), true) . time());

        // 将验证码存储到 Redis 或 Session，有效期 5 分钟
        $captchaKey = 'captcha:' . $token;
        if ($this->redis instanceof Redis) {
            $this->redis->setex($captchaKey, 300, $code); // 5分钟过期
        } else {
            $this->session->__set($captchaKey, ['value' => $code, 'expire' => time() + 300]);
        }

        // 创建图片
        $width = 120;
        $height = 40;
        $image = imagecreatetruecolor($width, $height);

        // 设置颜色
        $bgColor = imagecolorallocate($image, 240, 240, 240); // 浅灰色背景
        $textColor = imagecolorallocate($image, 51, 51, 51); // 深灰色文字
        $lineColor = imagecolorallocate($image, 200, 200, 200); // 浅灰色干扰线

        // 填充背景
        imagefill($image, 0, 0, $bgColor);

        // 添加干扰线
        for ($i = 0; $i < 3; $i++) {
            imageline($image, rand(0, $width), rand(0, $height), rand(0, $width), rand(0, $height), $lineColor);
        }

        // 添加干扰点
        for ($i = 0; $i < 50; $i++) {
            imagesetpixel($image, rand(0, $width), rand(0, $height), $lineColor);
        }

        // 写入验证码文字
        $fontSize = 5; // 使用内置字体
        $x = 20;
        $y = 15;
        for ($i = 0; $i < strlen($code); $i++) {
            // 随机颜色
            $charColor = imagecolorallocate($image, rand(0, 100), rand(0, 100), rand(0, 100));
            // 随机位置偏移
            $charX = $x + ($i * 25) + rand(-3, 3);
            $charY = $y + rand(-5, 5);
            // 写入字符
            imagestring($image, $fontSize, $charX, $charY, $code[$i], $charColor);
        }

        // 输出为 base64
        ob_start();
        imagepng($image);
        $imageData = ob_get_contents();
        ob_end_clean();
        imagedestroy($image);

        $base64 = 'data:image/png;base64,' . base64_encode($imageData);

        // 返回 base64 图片和 token
        return $this->appSuccess([
            'image' => $base64,
            'token' => $token
        ], '验证码生成成功');
    }

    public function createCaptcha2Action()
    {
        // 检查 GD 库是否可用
        if (!function_exists('imagecreatetruecolor')) {
            return $this->appError('服务器不支持图片生成', 500);
        }

        // 获取 result 参数
        $result = isset($_GET['result']) ? intval($_GET['result']) : 0;
        if ($result <= 0 || $result > 100) {
            return $this->appError('无效的结果参数', 400);
        }

        // 根据 result 生成运算式
        $formula = $this->generateFormula($result);
        if (!$formula) {
            return $this->appError('生成运算式失败', 500);
        }

        // 创建图片（增大尺寸以容纳更大的字体，高度匹配前端42px）
        $width = 220;
        $height = 42;
        $image = imagecreatetruecolor($width, $height);

        // 设置颜色
        $bgColor = imagecolorallocate($image, 230, 247, 255); // 浅蓝色背景（类似绿色背景效果）
        $textColor = imagecolorallocate($image, 24, 144, 255); // 蓝色文字
        $lineColor = imagecolorallocate($image, 145, 213, 255); // 浅蓝色干扰线

        // 填充背景
        imagefill($image, 0, 0, $bgColor);

        // 添加干扰线
        for ($i = 0; $i < 2; $i++) {
            imageline($image, rand(0, $width), rand(0, $height), rand(0, $width), rand(0, $height), $lineColor);
        }

        // 添加干扰点
        for ($i = 0; $i < 30; $i++) {
            imagesetpixel($image, rand(0, $width), rand(0, $height), $lineColor);
        }

        // 尝试使用 TrueType 字体，如果不可用则使用内置字体
        $useTTF = false;
        $fontPath = null;
        $ttfFontSize = 20; // TrueType 字体大小
        
        // 尝试查找系统字体（常见路径）
        $possibleFonts = [
            '/System/Library/Fonts/Helvetica.ttc',
            '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/Windows/Fonts/arial.ttf',
            '/Windows/Fonts/arialbd.ttf',
        ];
        
        foreach ($possibleFonts as $font) {
            if (file_exists($font) && function_exists('imagettftext')) {
                $fontPath = $font;
                $useTTF = true;
                break;
            }
        }
        
        // 计算文字居中位置
        $textLength = strlen($formula);
        
        if ($useTTF) {
            // 使用 TrueType 字体
            $bbox = imagettfbbox($ttfFontSize, 0, $fontPath, $formula);
            $totalWidth = $bbox[4] - $bbox[0];
            $textHeight = $bbox[1] - $bbox[7];
            $startX = ($width - $totalWidth) / 2;
            $y = ($height + $textHeight) / 2; // 垂直居中
            
            // 使用固定深蓝色，更清晰
            $charColor = imagecolorallocate($image, 20, 100, 200);
            imagettftext($image, $ttfFontSize, 0, $startX, $y, $charColor, $fontPath, $formula);
        } else {
            // 使用内置字体，增大字符间距和尺寸
            $fontSize = 5; // 内置字体最大尺寸
            $charWidth = 16; // 增大字符间距
            $totalWidth = $textLength * $charWidth;
            $startX = ($width - $totalWidth) / 2;
            $y = 20; // 垂直居中位置（字体高度约13px，42px高度居中）
            
            // 写入每个字符，使用更深的蓝色
            for ($i = 0; $i < $textLength; $i++) {
                $char = $formula[$i];
                // 使用更深的蓝色，更清晰
                $charColor = imagecolorallocate($image, 20, 100, 200);
                // 位置偏移（减小随机偏移，让字体更清晰）
                $charX = $startX + ($i * $charWidth) + rand(-1, 1);
                $charY = $y + rand(-1, 1);
                // 写入字符
                imagestring($image, $fontSize, $charX, $charY, $char, $charColor);
            }
        }

        // 输出为 base64
        ob_start();
        imagepng($image);
        $imageData = ob_get_contents();
        ob_end_clean();
        imagedestroy($image);

        $base64 = 'data:image/png;base64,' . base64_encode($imageData);

        // 返回 base64 图片
        return $this->appSuccess([
            'image' => $base64
        ], '验证码生成成功');
    }

    /**
     * 根据结果生成运算式
     * @param int $result 目标结果
     * @return string|false 返回运算式字符串，如 "1 + 7 = ?" 或 "9 - 1 = ?"
     */
    private function generateFormula($result)
    {
        // 随机选择加法或减法
        $operation = rand(0, 1) ? '+' : '-';
        
        if ($operation === '+') {
            // 加法：num1 + num2 = result
            // 确保 num1 和 num2 都是正数，且 num1 + num2 = result
            $num1 = rand(1, max(1, $result - 1));
            $num2 = $result - $num1;
            if ($num2 <= 0) {
                $num2 = 1;
                $num1 = $result - $num2;
            }
            return $num1 . ' + ' . $num2 . ' = ?';
        } else {
            // 减法：num1 - num2 = result
            // 确保 num1 > num2，且 num1 - num2 = result
            $num2 = rand(1, max(1, min(20, $result)));
            $num1 = $result + $num2;
            return $num1 . ' - ' . $num2 . ' = ?';
        }
    }


    /** 取得轮播图 数据 ***/
    public function getCarouselAction()
    {
        $sql = "SELECT * FROM caipiao_lunbotu WHERE state = 1 ORDER BY sort ASC";
        $carousel = $GLOBALS['db']->getAll($sql);
        return $this->appSuccess($carousel);
    }
    /** 取得帮助文章列表   */
    public function getHelpListAction()
    {
        $sql = "SELECT * FROM caipiao_activity WHERE status = 1 and location='内页' ORDER BY sort DESC ";
        $helps = $GLOBALS['db']->getAll($sql);
        return $this->appSuccess($helps);
    }

    //上下分测试 
    public function addMoneyAction()
    {
         $amount = '100';
         $merchantaccount ='ms99yys'; 
$username = 'user001';
$gametype = '1';
$serialNumber = 'TEST'.date('YmdHis');
$type = 1;  //1加钱 2扣钱
$zgpSecret = 'VDUJzWHDGM5h8D60e4J3zyEkZ9KMy5OY';
         $result = casinoService::addMoney($username, $merchantaccount, $gametype, $serialNumber, $amount, $type, $zgpSecret);
         return $this->appSuccess($result);
    }

    /**
     * POST /api/index/uploadImage
     * 上传图片（用于理赔等场景）
     * 严格限制：只允许上传 png、jpg、jpeg 格式的图片
     */
    public function uploadImageAction()
    {
        // 验证用户登录
        $userId = $this->requireUserId();
        if (!$userId) {
            return false; // requireUserId 已经处理了错误响应
        }

        // 检查是否有上传文件
        if (!isset($_FILES['file']) || !isset($_FILES['file']['tmp_name'])) {
            return $this->appError('请选择要上传的图片', 400);
        }

        $file = $_FILES['file'];

        // 检查上传错误
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => '上传的文件超过了限制的大小',
                UPLOAD_ERR_FORM_SIZE => '上传的文件超过了 指令限制的大小',
                UPLOAD_ERR_PARTIAL => '文件只有部分被上传',
                UPLOAD_ERR_NO_FILE => '没有文件被上传',
                UPLOAD_ERR_NO_TMP_DIR => '找不到临时文件夹',
                UPLOAD_ERR_CANT_WRITE => '文件写入失败',
                UPLOAD_ERR_EXTENSION => '程序停止了文件上传'
            ];
            $errorMsg = $errorMessages[$file['error']] ?? '文件上传失败';
            return $this->appError($errorMsg, 400);
        }

        // 验证文件大小（5MB）
        $maxSize = 5 * 1024 * 1024; // 5MB
        if ($file['size'] > $maxSize) {
            return $this->appError('图片大小不能超过 5MB', 400);
        }

        // 获取文件扩展名（严格验证）
        $fileName = $file['name'];
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        // 严格限制：只允许 png、jpg、jpeg
        $allowedExtensions = ['png', 'jpg', 'jpeg'];
        if (!in_array($extension, $allowedExtensions)) {
            return $this->appError('只支持 PNG、JPG、JPEG 格式的图片', 400);
        }

        // 验证 MIME 类型（双重验证，更安全）
        $allowedMimeTypes = [
            'image/png',
            'image/jpeg',
            'image/jpg'
        ];
        $fileType = $file['type'];
        if (!in_array($fileType, $allowedMimeTypes)) {
            return $this->appError('文件类型不正确，只支持 PNG、JPG、JPEG 格式的图片', 400);
        }

        // 使用 getimagesize 进一步验证（防止伪造文件扩展名）
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            return $this->appError('不是有效的图片文件', 400);
        }

        // 验证图片类型是否匹配
        $imageMimeTypes = [
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg'
        ];
        $detectedType = isset($imageMimeTypes[$imageInfo[2]]) ? $imageMimeTypes[$imageInfo[2]] : null;
        if (!$detectedType || !in_array($detectedType, ['png', 'jpg'])) {
            return $this->appError('图片格式验证失败，只支持 PNG、JPG、JPEG 格式', 400);
        }

        // 确保扩展名与检测到的类型匹配（jpeg 统一转为 jpg）
        if ($detectedType === 'jpg' && $extension === 'jpeg') {
            $extension = 'jpg';
        } elseif ($detectedType === 'png' && $extension !== 'png') {
            return $this->appError('文件扩展名与图片类型不匹配', 400);
        } elseif ($detectedType === 'jpg' && !in_array($extension, ['jpg', 'jpeg'])) {
            return $this->appError('文件扩展名与图片类型不匹配', 400);
        }

        // 生成唯一文件名
        $newFileName = 'claim_' . $userId . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;

        // 上传目录
         $uploadDir = APP_PATH . '/public/uploads/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                return $this->appError('上传目录创建失败', 500);
            }
        }

        // 检查目录是否可写
        if (!is_writable($uploadDir)) {
            return $this->appError('上传目录不可写', 500);
        }

        $filePath = $uploadDir . $newFileName;

        // 移动上传的文件
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return $this->appError('文件保存失败', 500);
        }

        // 返回文件URL（相对于 public 目录）
        $fileUrl = '/uploads/' . $newFileName;

        // 返回成功响应（格式与前端期望一致）
        return $this->appSuccess([
            $fileUrl  // 返回数组格式，前端会取第一个元素
        ]);
    }
}
