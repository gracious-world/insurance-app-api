<?php

    /**
     * 所有在Bootstrap类中, 以_init开头的方法, 都会被Yaf调用,
     * 这些方法, 都接受一个参数:Yaf_Dispatcher $dispatcher
     * 调用的次序, 和申明的次序相同
     */
    class Bootstrap extends Yaf_Bootstrap_Abstract
    {

        private $_config;
        private $_db = null;
        private $_mc = null;
        private $_redis = null;
        private $_mongodb = null;

        public function _initConfig()
        {
            define('IN_PRJ', true);
            
            // 加载 Composer autoload（必须在其他导入之前）
            if (file_exists(APP_PATH . '/vendor/autoload.php')) {
                require_once APP_PATH . '/vendor/autoload.php';
            }
            
            //载入传统函数
            Yaf_Loader::import(APP_PATH . '/application/library/common.php');
            Yaf_Loader::import(APP_PATH . '/application/library/BaseApiController.php');
            Yaf_Loader::import(APP_PATH . '/application/library/BaseAppController.php');
            $this->_config = Yaf_Application::app()->getConfig();
            Yaf_Registry::set("config", $this->_config);
        }

        //初始化DB
        public function _initDb(Yaf_Dispatcher $dispatcher)
        {
            $this->_db = new mysql($this->_config->database->config->m->toArray());
            Yaf_Registry::set('_db', $this->_db);
        }

        public function _initMemcached(Yaf_Dispatcher $dispatcher)
        {
            //memcached 扩展
            //这个暂时不开
            $mc_server = $this->_config->memcached;

            if ($mc_server['isopen'] != 0) {

                $this->_mc = new memcached();
                $this->_mc->addServer($mc_server['host'], $mc_server['port']);
                Yaf_Registry::set('_mc', $this->_mc);
            }
 
        }
        /**
         * redis 设置
         */
        public function _initRedis(Yaf_Dispatcher $dispatcher)
        {
            //redis 扩展
            // 与memcached 建议选其中一个
            $redis_server = $this->_config->redis;

            if ($redis_server['isopen'] != 0) {
                $this->_redis = new Redis();

                $this->_redis->connect($redis_server['host'], $redis_server['port']);
                if ($redis_server['pwd'] != '') {
                    $this->_redis->auth($redis_server['pwd']); //密码验证
                }
                $this->_redis->select($redis_server['index']);

                Yaf_Registry::set('_redis', $this->_redis);
            }
 
        }

        /**
         * MongoDB 设置
         */
        public function _initMongodb(Yaf_Dispatcher $dispatcher)
        {
            // MongoDB 扩展
            $mongodb_config = $this->_config->mongodb;

            if ($mongodb_config['isopen'] != 0) {
                try {
                    // 检查 MongoDB PHP 扩展是否已安装
                    if (!extension_loaded('mongodb')) {
                        throw new Exception('MongoDB PHP 扩展未安装，请安装 php-mongodb 扩展');
                    }
                    
                    // 确保 Composer autoload 已加载
                    if (file_exists(APP_PATH . '/vendor/autoload.php')) {
                        require_once APP_PATH . '/vendor/autoload.php';
                    }
                    
                    // 检查 MongoDB\Client 类是否存在（触发 Composer 自动加载）
                    if (!class_exists('MongoDB\Client', true)) {
                        throw new Exception('MongoDB\Client 类未找到，请运行 composer install 安装依赖');
                    }
                    
                    // 构建 MongoDB 连接 URI
                    $uri = 'mongodb://';
                    
                    // 如果有用户名和密码，添加到 URI
                    if (!empty($mongodb_config['user']) && !empty($mongodb_config['pwd'])) {
                        $uri .= urlencode($mongodb_config['user']) . ':' . urlencode($mongodb_config['pwd']) . '@';
                    }
                    
                    $uri .= $mongodb_config['host'] . ':' . $mongodb_config['port'];
                    
                    // 构建 URI 查询参数
                    $uriParams = [];
                    if (!empty($mongodb_config['authSource'])) {
                        $uriParams['authSource'] = $mongodb_config['authSource'];
                    }
                    if (!empty($mongodb_config['authMechanism'])) {
                        $uriParams['authMechanism'] = $mongodb_config['authMechanism'];
                    }
                    
                    // 如果有查询参数，添加到 URI
                    if (!empty($uriParams)) {
                        $uri .= '/?' . http_build_query($uriParams);
                    }
                    
                    // 使用 Composer 的 MongoDB 库 (mongodb/mongodb)
                    // 使用 MongoDB\Client 类，提供更高级的封装
                    $client = new \MongoDB\Client($uri);
                    
                    // 直接存储 Database 对象（更简洁）
                    $this->_mongodb = $client->selectDatabase($mongodb_config['dbname']);

                    // 将 MongoDB 实例存储到 Registry，方便全局使用
                    Yaf_Registry::set('_mongodb', $this->_mongodb);
                } catch (Exception $e) {
                    // 记录错误但不中断应用启动
                    error_log('MongoDB 连接失败: ' . $e->getMessage());
                    $this->_mongodb = null;
                }
            }
        } 

        //到路由设置 了
        public function _initRoute(Yaf_Dispatcher $dispatcher)
        {
            $router = Yaf_Application::app()->getDispatcher()->getRouter();
            $simpleRoute = new Yaf_Route_Simple('m', 'c', 'a');
            $router->addRoute('simple_route', $simpleRoute);
 
            // 交易所前端 API 路由 - 路由到默认模块的 App/Index 控制器
            // 注意：具体路由要放在通用路由之前，确保优先级
            // 路由匹配顺序：后添加的路由优先匹配，所以先添加通用路由，再添加具体路由
            
            // 新增：将 /api/index/* 路由到 Api_Index 控制器（通用路由，处理所有 /api/index/xxx 请求）
            // 注意：不指定 module，让 Yaf 在默认的 controllers 目录下查找
            $router->addRoute(
                'api_index_route',
                new Yaf_Route_Rewrite('/api/index/:action', ['controller' => 'Api_Index', 'action' => ':action'])
            );
            
            // 新增：将 /api/home/* 路由到 Api_Home 控制器
            $router->addRoute(
                'api_home_route',
                new Yaf_Route_Rewrite('/api/home/:action', ['controller' => 'Api_Home', 'action' => ':action'])
            );
            
            // 新增：将 /api/user/* 路由到 Api_User 控制器（放在最后，确保优先匹配）
            // 注意：Yaf 路由匹配顺序是后添加的路由优先匹配
            $router->addRoute(
                'api_user_route',
                new Yaf_Route_Rewrite('/api/user/:action', ['controller' => 'Api_User', 'action' => ':action'])
            );
            
            // 新增：将 /api/pay/* 路由到 Api_Pay 控制器
            $router->addRoute(
                'api_pay_route',
                new Yaf_Route_Rewrite('/api/pay/:action', ['controller' => 'Api_Pay', 'action' => ':action'])
            );
            
            // 新增：将 /api/daishou/* 路由到 Api_Daishou 控制器（支付回调）
            $router->addRoute(
                'api_daishou_route',
                new Yaf_Route_Rewrite('/api/daishou/:action', ['controller' => 'Api_Daishou', 'action' => ':action'])
            );
            
            // 新增：将 /api/daifu/* 路由到 Api_Daifu 控制器（代付回调）
            $router->addRoute(
                'api_daifu_route',
                new Yaf_Route_Rewrite('/api/daifu/:action', ['controller' => 'Api_Daifu', 'action' => ':action'])
            );
            
            // // 将 /api/app/index/initConfig 路由到默认模块的 App_Index 控制器的 initConfig action
            // $router->addRoute(
            //     'api_app_index_init_config',
            //     new Yaf_Route_Rewrite('/api/app/index/initConfig', ['controller' => 'App_Index', 'action' => 'initConfig'])
            // );
            
            // // 其他具体路由（优先级高于通用路由）
            // $router->addRoute(
            //     'api_app_user_login',
            //     new Yaf_Route_Rewrite('/api/app/user/login', ['controller' => 'App_Index', 'action' => 'userLogin'])
            // );
            // $router->addRoute(
            //     'api_app_user_info',
            //     new Yaf_Route_Rewrite('/api/app/user/info', ['controller' => 'App_Index', 'action' => 'userInfo'])
            // );
             
            // // 单层路径路由：/api/app/downMarket -> App_Index 控制器的 downMarket action
            // $router->addRoute(
            //     'api_app_down_market',
            //     new Yaf_Route_Rewrite('/api/app/downMarket', ['controller' => 'App_Index', 'action' => 'downMarket'])
            // );
            
            // MongoDB 测试路由：/api/app/testMongodb -> Api_Index 控制器的 testMongodb action
            $router->addRoute(
                'api_app_test_mongodb',
                new Yaf_Route_Rewrite('/api/app/testMongodb', ['controller' => 'Api_Index', 'action' => 'testMongodb'])
            );
        } 

        //装载要加到的MODEL类
        public function _initModels(Yaf_Dispatcher $dispatcher)
        {
            // 使用 require_once 确保文件被加载
            require_once APP_PATH . '/application/models/configs.php';
            require_once APP_PATH . '/application/models/user.php'; //会员 
            
            // 如果 users_logs.php 存在则加载
            $usersLogsFile = APP_PATH . '/application/models/users_logs.php';
            if (file_exists($usersLogsFile)) {
                require_once $usersLogsFile;
            }
        } 

    }