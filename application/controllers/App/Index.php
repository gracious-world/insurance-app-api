<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 交易所前端 API 控制器
 * 处理 /api/app/ 下的所有接口
 * 使用 BaseAppController，响应格式为 {code, message, data}
 * 
 * Yaf 控制器命名规则：
 * - 文件路径：application/controllers/app/Index.php（小写 app 目录）
 * - 控制器名：App_Index（Yaf 会将目录名首字母大写，所以 app_Index 变成 App_Index）
 * - 类名：IndexController（文件名首字母大写 + Controller）
 * 
 * 注意：如果服务器上目录是大写 App，则控制器名使用 App_Index
 *       如果服务器上目录是小写 app，Yaf 会自动将控制器名首字母大写，也使用 App_Index
 */
class App_IndexController  extends BaseAppController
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
        if ($ips = configs::getIps()) {
            $ip = $_SERVER["REMOTE_ADDR"];
            foreach ($ips as $k => $v) {
                if ($v['ip_addr'] == $ip) {
                    return $this->appError('当前 IP 已经禁止访问', 403);
                }
            }
        }
    }
 
    /**
     * GET /api/app/index/initConfig
     * 获取初始化配置
     */
    public function initConfigAction()
    {
        $config = configs::getConfigs(); // 使用 getConfigs() 方法（复数）
        
        // 使用 BaseAppController 的 appSuccess 方法，返回交易所前端格式
        // 返回: {"code": 200, "message": "success", "data": {...}}
        return $this->appSuccess($config);
    }


    /**
     * 获得市场行情 /api/app/downMarket
     * 从 MongoDB 集合 market_kline_btcusdt 查询数据
     */
    public function downMarketAction()
    {
 
            // 获取 MongoDB 数据库实例（直接是 Database 对象）
            $database = Yaf_Registry::get('_mongodb');
            
 
            
            // 选择集合（更简洁的 API）
            $collection = $database->selectCollection('market_kline_btcusdt');
            
            // 构建查询条件（空数组表示查询所有）
            $filter = [];
            
            // 构建查询选项（按 _id 倒序，限制 100 条）
            $options = [
                'sort' => ['_id' => -1],
                'limit' => 100
            ];
            
            // 直接使用 find() 方法（更简洁的 API）
            $cursor = $collection->find($filter, $options);
            
            // 将结果转换为数组
            // 注意：MongoDB\Model\BSONDocument 没有 toArray() 方法
            // 使用 json_encode/json_decode 是最兼容的转换方式
            $data = [];
            foreach ($cursor as $document) {
                $data[] = json_decode(json_encode($document), true);
            }
            
            return $this->appSuccess([
                'list' => $data,
                'total' => count($data)
            ]);
           
         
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
 
}