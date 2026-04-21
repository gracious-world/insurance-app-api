<?php
//--- dd 
/**
     * YAF 极速框架 BY KK
     */
    $stime = microtime(true);
    $smemory = memory_get_usage(); // 313864
    define("APP_PATH", realpath(dirname(__FILE__) . '/../'));  //realpath(dirname(__FILE__) . '/../')); /* 指向public的上一级 */
    define('APPLICATION_PATH', dirname(__FILE__));
    define('ENV', 'develop'); //develop  , product  ,test
    define('RUN_ENV', '1'); //develop  ,   ,test  ,product
    define("LOG_PATH", dirname(__FILE__) . '/../logs/');
    define("MAIN_DOMAIN", $_SERVER['HTTP_HOST']);
 
    /*
     * 之所有要先包含 init.php 而不放在Bootstrap.php 里,
     * 因为这样可以根据 ENV 来判断要不要抛出 YAF 本身的前置错误
     * 如配置出错了, 不包含 init.php 会一片空白, 包含了在 DEV 下则会抛出错误提示
     */
    Yaf_Loader::import(APP_PATH . '/application/init.php');
	//第二个参数用来区分开发环境、测试环境、生产环境配置 对应config中内容
    $app = new Yaf_Application(APP_PATH . "/conf/application.ini", ENV);

    $app->getDispatcher()->throwException(FALSE)->setErrorHandler('yofErrorHandler', E_ALL ^ E_NOTICE);
    $app->bootstrap()->run();
        
 
    // $etime = microtime(true);
    // $total = $etime - $stime;

    //     echo "<div style='display:block; text-align: center;color: #ccc; '><br />[页面执行时间：{$total} ]秒";
    //     $ememory = memory_get_usage(); // 313952
    //     echo "<br />[ 内存使用量：" . (($ememory - $smemory ) / 1024) . " KB ]  </div>";

?>
