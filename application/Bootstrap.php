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
 
            $router->addRoute(
                'api_admin_login',
                new Yaf_Route_Rewrite('/api/admin/login', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'login'])
            );
            $router->addRoute(
                'api_admin_logout',
                new Yaf_Route_Rewrite('/api/admin/logout', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'logout'])
            );
            $router->addRoute(
                'api_admin_user_info',
                new Yaf_Route_Rewrite('/api/admin/user/info', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'userInfo'])
            );
            $router->addRoute(
                'api_system_menus',
                new Yaf_Route_Rewrite('/api/system/menus/simple', ['module' => 'Api', 'controller' => 'System', 'action' => 'menusSimple'])
            );
            $router->addRoute(
                'api_dashboard_console',
                new Yaf_Route_Rewrite('/api/console', ['module' => 'Api', 'controller' => 'Dashboard', 'action' => 'console'])
            );
            $router->addRoute(
                'api_dashboard_console_alias',
                new Yaf_Route_Rewrite('/api/dashboard/console', ['module' => 'Api', 'controller' => 'Dashboard', 'action' => 'console'])
            );
            $router->addRoute(
                'api_user_list',
                new Yaf_Route_Rewrite('/api/user/list', ['module' => 'Api', 'controller' => 'User', 'action' => 'list'])
            );
            $router->addRoute(
                'api_user_real_list',
                new Yaf_Route_Rewrite('/api/user/real/list', ['module' => 'Api', 'controller' => 'User', 'action' => 'realList'])
            );
            $router->addRoute(
                'api_user_real_approve',
                new Yaf_Route_Rewrite('/api/user/real/approve', ['module' => 'Api', 'controller' => 'User', 'action' => 'realApprove'])
            );
            $router->addRoute(
                'api_user_real_reject',
                new Yaf_Route_Rewrite('/api/user/real/reject', ['module' => 'Api', 'controller' => 'User', 'action' => 'realReject'])
            );
            $router->addRoute(
                'api_user_message',
                new Yaf_Route_Rewrite('/api/user/message', ['module' => 'Api', 'controller' => 'User', 'action' => 'message'])
            );
            $router->addRoute(
                'api_user_message_create',
                new Yaf_Route_Rewrite('/api/user/message/create', ['module' => 'Api', 'controller' => 'User', 'action' => 'messageCreate'])
            );
            $router->addRoute(
                'api_user_wallet',
                new Yaf_Route_Rewrite('/api/user/wallet', ['module' => 'Api', 'controller' => 'User', 'action' => 'wallet'])
            );
            $router->addRoute(
                'api_user_logs',
                new Yaf_Route_Rewrite('/api/user/logs', ['module' => 'Api', 'controller' => 'User', 'action' => 'walletLogs'])
            );
            $router->addRoute(
                'api_currency_market',
                new Yaf_Route_Rewrite('/api/currency/market', ['module' => 'Api', 'controller' => 'Currency', 'action' => 'market'])
            );
            $router->addRoute(
                'api_currency_market_detail',
                new Yaf_Route_Rewrite('/api/currency/market/:id', ['module' => 'Api', 'controller' => 'Currency', 'action' => 'marketDetail'], ['method' => 'GET'])
            );
            $router->addRoute(
                'api_currency_market_update',
                new Yaf_Route_Rewrite('/api/currency/market/:id', ['module' => 'Api', 'controller' => 'Currency', 'action' => 'marketUpdate'], ['method' => 'PUT'])
            );
            $router->addRoute(
                'api_currency_contract_config',
                new Yaf_Route_Rewrite('/api/currency/contract-config', ['module' => 'Api', 'controller' => 'Currency', 'action' => 'contractConfig'])
            );
            $router->addRoute(
                'api_currency_option_config',
                new Yaf_Route_Rewrite('/api/currency/option-config', ['module' => 'Api', 'controller' => 'Currency', 'action' => 'optionConfig'])
            );
            $router->addRoute(
                'api_finance_recharge',
                new Yaf_Route_Rewrite('/api/finance/recharge', ['module' => 'Api', 'controller' => 'Finance', 'action' => 'recharge'])
            );
            $router->addRoute(
                'api_finance_withdraw',
                new Yaf_Route_Rewrite('/api/finance/withdraw', ['module' => 'Api', 'controller' => 'Finance', 'action' => 'withdraw'])
            );
            $router->addRoute(
                'api_finance_account_change',
                new Yaf_Route_Rewrite('/api/finance/account-change', ['module' => 'Api', 'controller' => 'Finance', 'action' => 'accountChange'])
            );
            $router->addRoute(
                'api_finance_commission',
                new Yaf_Route_Rewrite('/api/finance/commission', ['module' => 'Api', 'controller' => 'Finance', 'action' => 'commission'])
            );
            $router->addRoute(
                'api_market_coin_control',
                new Yaf_Route_Rewrite('/api/market/coin-control', ['module' => 'Api', 'controller' => 'Market', 'action' => 'coinControl'])
            );
            $router->addRoute(
                'api_market_kline_history',
                new Yaf_Route_Rewrite('/api/market/kline-history', ['module' => 'Api', 'controller' => 'Market', 'action' => 'klineHistory'])
            );
            $router->addRoute(
                'api_orders_spot',
                new Yaf_Route_Rewrite('/api/orders/spot', ['module' => 'Api', 'controller' => 'Order', 'action' => 'spot'])
            );
            $router->addRoute(
                'api_orders_contract',
                new Yaf_Route_Rewrite('/api/orders/contract', ['module' => 'Api', 'controller' => 'Order', 'action' => 'contract'])
            );
            $router->addRoute(
                'api_orders_second_contract',
                new Yaf_Route_Rewrite('/api/orders/second-contract', ['module' => 'Api', 'controller' => 'Order', 'action' => 'secondContract'])
            );
            $router->addRoute(
                'api_orders_finance_order',
                new Yaf_Route_Rewrite('/api/orders/finance-order', ['module' => 'Api', 'controller' => 'Order', 'action' => 'financeOrder'])
            );
            $router->addRoute(
                'api_orders_loan_list',
                new Yaf_Route_Rewrite('/api/orders/loan-list', ['module' => 'Api', 'controller' => 'Order', 'action' => 'loanList'])
            );
            // 运营配置相关路由
            $router->addRoute(
                'api_operation_recharge_config',
                new Yaf_Route_Rewrite('/api/operation/recharge-config', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'rechargeConfig'])
            );
            $router->addRoute(
                'api_operation_recharge_config_save',
                new Yaf_Route_Rewrite('/api/operation/recharge-config/save', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'rechargeConfigSave'])
            );
            $router->addRoute(
                'api_operation_recharge_config_upload',
                new Yaf_Route_Rewrite('/api/operation/recharge-config/upload', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'rechargeConfigUpload'])
            );
            // 提款配置相关路由
            $router->addRoute(
                'api_operation_withdraw_config',
                new Yaf_Route_Rewrite('/api/operation/withdraw-config', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'withdrawConfig'])
            );
            $router->addRoute(
                'api_operation_withdraw_config_save',
                new Yaf_Route_Rewrite('/api/operation/withdraw-config/save', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'withdrawConfigSave'])
            );
            $router->addRoute(
                'api_operation_withdraw_config_upload',
                new Yaf_Route_Rewrite('/api/operation/withdraw-config/upload', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'withdrawConfigUpload'])
            );
            // 质押理财配置相关路由
            $router->addRoute(
                'api_operation_pledge_finance_config',
                new Yaf_Route_Rewrite('/api/operation/pledge-finance-config', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'pledgeFinanceConfig'])
            );
            $router->addRoute(
                'api_operation_pledge_finance_config_create',
                new Yaf_Route_Rewrite('/api/operation/pledge-finance-config', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'pledgeFinanceConfigCreate'], ['method' => 'POST'])
            );
            $router->addRoute(
                'api_operation_pledge_finance_config_update',
                new Yaf_Route_Rewrite('/api/operation/pledge-finance-config/:id', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'pledgeFinanceConfigUpdate'], ['method' => 'PUT'])
            );
            $router->addRoute(
                'api_operation_pledge_finance_config_delete',
                new Yaf_Route_Rewrite('/api/operation/pledge-finance-config/:id', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'pledgeFinanceConfigDelete'], ['method' => 'DELETE'])
            );
            $router->addRoute(
                'api_operation_pledge_finance_config_upload',
                new Yaf_Route_Rewrite('/api/operation/pledge-finance-config/upload', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'pledgeFinanceConfigUpload'])
            );
            // 借款配置相关路由
            $router->addRoute(
                'api_operation_loan_config',
                new Yaf_Route_Rewrite('/api/operation/loan-config', ['module' => 'Api', 'controller' => 'Operation', 'action' => 'loanConfig'])
            );
            // 文章公告相关路由
            $router->addRoute(
                'api_articles_news_list',
                new Yaf_Route_Rewrite('/api/articles/news-list', ['module' => 'Api', 'controller' => 'Article', 'action' => 'newsList'])
            );
            $router->addRoute(
                'api_articles_news_list_delete',
                new Yaf_Route_Rewrite('/api/articles/news-list/:id', ['module' => 'Api', 'controller' => 'Article', 'action' => 'newsListDelete'], ['method' => 'DELETE'])
            );
            $router->addRoute(
                'api_articles_help_center',
                new Yaf_Route_Rewrite('/api/articles/help-center', ['module' => 'Api', 'controller' => 'Article', 'action' => 'helpCenter'])
            );
            $router->addRoute(
                'api_articles_help_center_delete',
                new Yaf_Route_Rewrite('/api/articles/help-center/:id', ['module' => 'Api', 'controller' => 'Article', 'action' => 'helpCenterDelete'], ['method' => 'DELETE'])
            );
            $router->addRoute(
                'api_articles_notice_list',
                new Yaf_Route_Rewrite('/api/articles/notice-list', ['module' => 'Api', 'controller' => 'Article', 'action' => 'noticeList'])
            );
            $router->addRoute(
                'api_articles_notice_list_delete',
                new Yaf_Route_Rewrite('/api/articles/notice-list/:id', ['module' => 'Api', 'controller' => 'Article', 'action' => 'noticeListDelete'], ['method' => 'DELETE'])
            );
            $router->addRoute(
                'api_articles_single_page',
                new Yaf_Route_Rewrite('/api/articles/single-page', ['module' => 'Api', 'controller' => 'Article', 'action' => 'singlePage'])
            );
            $router->addRoute(
                'api_articles_single_page_delete',
                new Yaf_Route_Rewrite('/api/articles/single-page/:id', ['module' => 'Api', 'controller' => 'Article', 'action' => 'singlePageDelete'], ['method' => 'DELETE'])
            );
            // 全局配置相关路由
            $router->addRoute(
                'api_admin_global_config',
                new Yaf_Route_Rewrite('/api/admin/global-config', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'globalConfig'])
            );
            $router->addRoute(
                'api_admin_global_config_save',
                new Yaf_Route_Rewrite('/api/admin/global-config/save', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'globalConfigSave'])
            );
            $router->addRoute(
                'api_admin_global_config_upload',
                new Yaf_Route_Rewrite('/api/admin/global-config/upload', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'globalConfigUpload'])
            );
            // 语言列表相关路由
            $router->addRoute(
                'api_admin_language_list',
                new Yaf_Route_Rewrite('/api/admin/language-list', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageList'])
            );
            $router->addRoute(
                'api_admin_language_list_delete',
                new Yaf_Route_Rewrite('/api/admin/language-list/:id', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageListDelete'], ['method' => 'DELETE'])
            );
            // 域名配置相关路由
            $router->addRoute(
                'api_admin_domain_config',
                new Yaf_Route_Rewrite('/api/admin/domain-config', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'domainConfig'])
            );
            $router->addRoute(
                'api_admin_domain_config_delete',
                new Yaf_Route_Rewrite('/api/admin/domain-config/:id', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'domainConfigDelete'], ['method' => 'DELETE'])
            );
            // 语言配置相关路由
            $router->addRoute(
                'api_admin_language_config',
                new Yaf_Route_Rewrite('/api/admin/language-config', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageConfig'])
            );
            $router->addRoute(
                'api_admin_language_config_list',
                new Yaf_Route_Rewrite('/api/admin/language-config/:id/list', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageConfigListView'])
            );
            $router->addRoute(
                'api_admin_language_config_generate',
                new Yaf_Route_Rewrite('/api/admin/language-config/:id/generate', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageConfigGenerate'], ['method' => 'POST'])
            );
            $router->addRoute(
                'api_admin_language_config_upload',
                new Yaf_Route_Rewrite('/api/admin/language-config/:id/upload', ['module' => 'Api', 'controller' => 'Admin', 'action' => 'languageConfigUpload'], ['method' => 'POST'])
            );
            // 管理员列表相关路由
            $router->addRoute(
                'api_admin_system_admin_list',
                new Yaf_Route_Rewrite('/api/admin-system/admin-list', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'adminList'])
            );
            $router->addRoute(
                'api_admin_system_admin_list_token',
                new Yaf_Route_Rewrite('/api/admin-system/admin-list/:id/token', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'adminListToken'])
            );
            $router->addRoute(
                'api_admin_system_admin_list_reset_token',
                new Yaf_Route_Rewrite('/api/admin-system/admin-list/:id/reset-token', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'adminListResetToken'], ['method' => 'POST'])
            );
            $router->addRoute(
                'api_admin_system_admin_list_delete',
                new Yaf_Route_Rewrite('/api/admin-system/admin-list/:id', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'adminListDelete'], ['method' => 'DELETE'])
            );
            // IP黑名单相关路由
            $router->addRoute(
                'api_admin_system_ip_blacklist',
                new Yaf_Route_Rewrite('/api/admin-system/ip-blacklist', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'ipBlacklist'])
            );
            $router->addRoute(
                'api_admin_system_ip_blacklist_delete',
                new Yaf_Route_Rewrite('/api/admin-system/ip-blacklist/:id', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'ipBlacklistDelete'], ['method' => 'DELETE'])
            );
            // 后台操作记录相关路由
            $router->addRoute(
                'api_admin_system_admin_log',
                new Yaf_Route_Rewrite('/api/admin-system/admin-log', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'adminLog'])
            );
            // 发送记录相关路由
            $router->addRoute(
                'api_admin_system_send_log',
                new Yaf_Route_Rewrite('/api/admin-system/send-log', ['module' => 'Api', 'controller' => 'AdminSystem', 'action' => 'sendLog'])
            );
            
            // 交易所前端 API 路由 - 路由到默认模块的 App/Index 控制器
            // 注意：具体路由要放在通用路由之前，确保优先级
            // 文件路径：application/controllers/App/Index.php（大写 App 目录，默认模块）
            // 控制器名：App_Index（目录名首字母大写_文件名首字母大写）
            // 类名：IndexController（文件名首字母大写 + Controller）
            // 注意：控制器在默认模块（application/controllers/），不需要指定 module
             
            // 将 /api/app/index/initConfig 路由到默认模块的 App_Index 控制器的 initConfig action
            $router->addRoute(
                'api_app_index_init_config',
                new Yaf_Route_Rewrite('/api/app/index/initConfig', ['controller' => 'App_Index', 'action' => 'initConfig'])
            );
            
            // 其他具体路由（优先级高于通用路由）
            $router->addRoute(
                'api_app_user_login',
                new Yaf_Route_Rewrite('/api/app/user/login', ['controller' => 'App_Index', 'action' => 'userLogin'])
            );
            $router->addRoute(
                'api_app_user_info',
                new Yaf_Route_Rewrite('/api/app/user/info', ['controller' => 'App_Index', 'action' => 'userInfo'])
            );
             
            // 单层路径路由：/api/app/downMarket -> App_Index 控制器的 downMarket action
            $router->addRoute(
                'api_app_down_market',
                new Yaf_Route_Rewrite('/api/app/downMarket', ['controller' => 'App_Index', 'action' => 'downMarket'])
            );
            
            // MongoDB 测试路由：/api/app/testMongodb -> App_Index 控制器的 testMongodb action
            $router->addRoute(
                'api_app_test_mongodb',
                new Yaf_Route_Rewrite('/api/app/testMongodb', ['controller' => 'App_Index', 'action' => 'testMongodb'])
            );
            
            // 交易所前端 API 路由前缀 - 使用路由前缀批量处理 /api/app/ 下的其他接口
            // 路由格式: /api/app/{controller}/{action}
            // 例如: /api/app/market/list -> 默认模块的 App_Index 控制器的 marketList action
            // 注意：这个路由会匹配所有 /api/app/xxx/yyy 格式的路径，但统一使用 App_Index 控制器
            $router->addRoute(
                'api_app_route',
                new Yaf_Route_Rewrite(
                    '/api/app/:controller/:action',
                    [
                        'controller' => 'App_Index',  // 固定使用 App_Index 控制器（对应 App/Index.php，默认模块）
                        'action' => ':action'   // 动态 action，从 URL 中获取
                    ]
                )
            );
            
            // 注意：未匹配的路由会由 ErrorController 的 errorAction 处理
            // 确保 application.dispatcher.catchException=True 已启用
            // Yaf 在路由失败时会抛出 Yaf_Exception_RouterFailed 异常
            // ErrorController 会捕获该异常并返回 404 错误
        } 

        //装载要加到的MODEL类
        public function _initModels(Yaf_Dispatcher $dispatcher)
        {
            Yaf_Loader::import(APP_PATH . '/application/models/configs.php'); //
            Yaf_Loader::import(APP_PATH . '/application/models/admins.php'); //管理员
            Yaf_Loader::import(APP_PATH . '/application/models/users.php'); //会员 
            Yaf_Loader::import(APP_PATH . '/application/models/currency.php'); //币种
            Yaf_Loader::import(APP_PATH . '/application/models/transaction.php'); //杠杆交易 
            Yaf_Loader::import(APP_PATH . '/application/models/recharge.php'); //充值 

            Yaf_Loader::import(APP_PATH . '/application/models/withdraw.php'); //
            Yaf_Loader::import(APP_PATH . '/application/models/feedback.php'); // 
            Yaf_Loader::import(APP_PATH . '/application/models/articles.php'); // 
            Yaf_Loader::import(APP_PATH . '/application/models/needle.php'); // 
            Yaf_Loader::import(APP_PATH . '/application/models/pays.php'); // 
            Yaf_Loader::import(APP_PATH . '/application/models/AdminMenu.php'); // 菜单

        } 
    

    }
    