<?php
    /**
     * 程序启动时的配置
     */
    error_reporting(E_ALL ^ E_NOTICE);
    date_default_timezone_set('Asia/Chongqing');

    define('CUR_DATE', date('Y-m-d'));
    define('CUR_DATETIME', date('Y-m-d H:i:s'));
    define('CUR_TIMESTAMP', time());

//定义LOG意义
    define('LOG_RUN', APP_PATH . '/logs/run/' . CUR_DATE . '.log'); //针对运行的信息
    define('LOG_DB', APP_PATH . '/logs/sysdb.log'); //针对数据库操作的信息

    define('LOG_FILE', APP_PATH . '/logs/error/' . CUR_DATE . '.log'); //针对错误的信息
// 以下为需要 define 的常量

    define('UPLOAD_PATH', APP_PATH . '/public/upload');
    define('CACHE_PATH', APP_PATH . '/public/data/cache'); //文件缓存 目录
    define('DEFAULT_PER_PAGE', 30);     // 每页显示记录数 全局常量 
   
     //支持的第三方支付 
     $GLOBALS['pays'] = array(
        "wechat_scan" =>"微信扫码", 
     );
    //全局支持的语言版本
 
     $GLOBALS['lang'] = array(
        "en" =>"en", 
        "zh" =>"简体中文",
        "hk" =>"繁体中文",
        "jp" =>"日语",
        "kr" =>"韩文",
        "spa" =>"spa",
        "fre" =>"fre",
        "yny" =>"yny", 
        "vn" =>"vn", 
        "pt" =>"pt", 
     );

    /*
     * DEV 下我们使用自定义输出错误, 这样能更好的 debug
     * PRODUCT 下则报 500, 记录错误至指定日志
     * 注: 由于这些不能输出至 html, 使用了比较恶心的处理方式. 
     *     
     */

    function yofErrorHandler($errno, $errstr, $errfile, $errline, $sql = '')
    {

        
        if (ENV != 'develop') {
            //正式环境
            file_put_contents(LOG_FILE, CUR_DATETIME . ' ' . $errno . PHP_EOL, FILE_APPEND);
            file_put_contents(LOG_FILE, CUR_DATETIME . ' ' . $errstr . PHP_EOL, FILE_APPEND);
            file_put_contents(LOG_FILE, CUR_DATETIME . ' ' . $errfile . PHP_EOL, FILE_APPEND);
            file_put_contents(LOG_FILE, CUR_DATETIME . ' ' . $errline . PHP_EOL, FILE_APPEND);

            header('HTTP/1.1 500 Internal Server Error');
            $html = '<html>
            <head><title>500 Internal Server Error</title></head>
            <body bgcolor="white">
            <center><h1>500 Internal Server Error</h1></center>
            <hr>
            </body>
        </html>';
            die($html);
        } else {
            //调试环境，随便输出
            echo "代码:" . $errno . "<BR>行".$errline."<BR>文件".$errfile;
            echo $errstr . '';
        }
    }
    