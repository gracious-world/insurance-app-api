<?php

    /**
     *  BaseController.php 控制器基类
     *
     */
    class BaseControllers extends Yaf_Controller_Abstract
    {

        protected static $view = null;

        const INIT_TEMPLATE = 1;
        const INIT_SESSION = 2;

        protected $request = null;
        public $session = null;
        static public $temp_path = APP_PATH . '/public/templates'; //默认为WEB前端

        public function isLogined()
        {
            return isset($GLOBALS['SESSION']['admin_id']) && $GLOBALS['SESSION']['admin_id'] > 0;
        }

        public function init()
        {
            //自定义模板加载
   
            yaf_Dispatcher::getInstance()->autoRender(FALSE);
            $this->setViewpath(self::$temp_path);
            //        $view = $this->initView();

  
            $GLOBALS['SESSION'] = $this->session = Yaf_Session::getInstance();


            $GLOBALS['db'] = Yaf_Registry::get('_db');
            $GLOBALS['mc'] = Yaf_Registry::get('_mc');
            $GLOBALS['redis'] = Yaf_Registry::get('_redis');
            $GLOBALS['configs'] = configs::getConfigs();
           // configs::setSession();
  
          //  unset($_SESSION);
            //设置一些登录后的常用显示数据
            if ($this->isLogined()) {
                $this->setCommonData();
            }
            if(empty($_COOKIE['language'])) {  
                $_COOKIE['language'] ="cn"; 
            }
            include_once(APP_PATH . '/public/language/language_'.$_COOKIE['language'].'.php');
            $this->getView()->assign('language', $language);
            return true;
        }

        //设置一些登录后的常用显示数据
        public function setCommonData()
        {
            //都是会员个人数据的多了 -
            //如果开了memcached就存在MEM里面
           // $user = users::getUserItem($GLOBALS['SESSION']['user_id']);
            //  $this->getView()->assign('user', $user);
            //   $this->initView()->_view->assign('user', $user);
            $admin = admins::getItem($GLOBALS['SESSION']['admin_id']); 
            $this->getView()->assign('admin',  $admin);

        }

        public function getSession($key)
        {
            return Yaf_Session::getInstance()->__get($key);
        }

        public function setSession($key, $val)
        {
            return Yaf_Session::getInstance()->__set($key, $val);
        }

        public function unsetSession($key)
        {
            return Yaf_Session::getInstance()->__unset($key);
        }

        // Clear cookie
        public function clearCookie($key)
        {
            setCookie($key, '');
        }

        /**
         * Set COOKIE
         */
        public function setCookie($key, $value, $expire = 3600, $path = '/', $domain = '', $httpOnly = FALSE)
        {
            setCookie($key, $value, CUR_TIMESTAMP + $expire, $path, $domain, $httpOnly);
        }

        /**
         * 获取cookie
         */
        public function getCookie($key)
        {
            return trim($_COOKIE[$key]);
        }

        static public function showMsgInstance($tempName, $data)
        {
            /*
             * 这里只设置和显示什么文件，内容和操作，在引用的方法里
             */

            $dispatcher = yaf_Dispatcher::getInstance();
            $dispatcher->initView(APP_PATH . '/public/templates')->assign("data", $data)->display($tempName);
            die();
        }

    }
    