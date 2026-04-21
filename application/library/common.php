<?php

    if (!defined('IN_PRJ')) {
        die('KCAH');
    }

    function exception_handler($e)
    {
        if ($e instanceof exception2) {
            print $e->formatThrowTrace('<br />');
        } else {
            echo "Unknown exception type,system halt";
        }
        exit(0);
    }

    /**
     * 
     *  提取 user-agent ,返回浏览器信息 和设备 
     * @param mixed $str
     * @param mixed $length
     * @param mixed $append
     * @param mixed $htmlspecialchars
     */
    function getUserDeviceAndBrowser($userAgent = '') {

        $deviceType = '未知';
        $browser = '未知';
    
        // 1. 设备类型判断
        if (preg_match('/(android|iphone|ipad|mobile)/i', $userAgent)) {
            $deviceType = '移动设备';
        } elseif (preg_match('/Windows/i', $userAgent)) {
            $deviceType = 'Windows PC';
        } elseif (preg_match('/Mac/i', $userAgent)) {
            $deviceType = 'Mac PC';
        } else {
            $deviceType = '其他设备';
        }
    
        // 2. 浏览器识别 (优先级从高到低)
        if (preg_match('/MSIE/i', $userAgent)) {
            $browser = 'Internet Explorer';
        } elseif (preg_match('/Trident/i', $userAgent)) { // IE 11
            $browser = 'Internet Explorer';
        } elseif (preg_match('/Firefox/i', $userAgent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Chrome/i', $userAgent) && !preg_match('/Edge/i', $userAgent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Edg/i', $userAgent)) { // Edge
            $browser = 'Edge';
        } elseif (preg_match('/Safari/i', $userAgent)) {
            $browser = 'Safari';
        }
    
        return [
            'userAgent' => $userAgent,
            'device' => $deviceType,
            'browser' => $browser
        ];
    }
    function subScreenStr($str, $length, $append = true, $htmlspecialchars = true)
    {
        if ($length === 0 || isset($str[$length]) === false) {
            if ($htmlspecialchars === true) {
                return htmlspecialchars($str, ENT_QUOTES);
            } else {
                return $str;
            }
        }

        $i = 0;
        $j = 0;
        $strLength = strlen($str);
        while ($i < $strLength) {
            if ($str[$i] >= "\x80") {
                if ($j + 2 > $length) {
                    break;
                } else {
                    $i += 3;
                    $j += 2;
                }
            } elseif ($j >= $length) {
                break;
            } else {
                ++$i;
                ++$j;
            }
        }

        if ($i === 0) {
            /* 处理字符串第一位字符是中文且 length = 1 的情况 */
            $newstr = mb_substr($str, 0, 1, 'UTF-8');
        } else {
            $newstr = substr($str, 0, $i);
        }

        if ($append && $str != $newstr) {
            $newstr .= '...';
        }

        if ($htmlspecialchars === true) {
            return htmlspecialchars($newstr, ENT_QUOTES);
        } else {
            return $newstr;
        }
    }

    /**
     * 递归得到目录下所有文件列表
     * @param string $path     当前路径
     * @param array  $allowExtensions    允许的扩展名
     * @param array  $unallowedExtensions  不允许的扩展名
     */
    function scan_dir($path, $allowExtensions = array(), $unallowedExtensions = array(
        ".", ".."))
    {
        $result = array();
        if ($handle = opendir($path)) {
            while (($item = readdir($handle)) !== false) {
                if (in_array($item, $unallowedExtensions)) {
                    continue;
                }
                if (is_dir($path . '/' . $item)) {
                    $result = array_merge($result, scandir_recursive($path . '/' . $item, $allowExtensions, $unallowedExtensions));
                } else {
                    if ($allowExtensions) {
                        if (($pos = strrpos($item, ".")) !== false) {
                            if (in_array(substr($item, $pos + 1), $allowExtensions)) {
                                $result[] = $path . '/' . $item;
                            }
                        }
                    } else {
                        $result[] = $path . '/' . $item;
                    }
                }
            }
        }

        return $result;
    }

    function used_memory()
    {
        return sprintf(' %0.3f MB', memory_get_usage(true) / 1048576);
    }

    function array_spec_key($array, $key, $unset_key = false)
    {
        if (empty($array) || !is_array($array)) {
            return array();
        }

        $new_array = array();
        foreach ($array AS $value) {
            if (!isset($value[$key])) {
                continue;
            }
            $value_key = $value[$key];
            if ($unset_key === true) {
                unset($value[$key]);
            }
            $new_array[$value_key] = $value;
        }

        return $new_array;
    }

    function header_403($content = '')
    {
        header2('Cache-Control: no-cache');
        header2($_SERVER['SERVER_PROTOCOL'] . ' 403', true, 403);

        exit("<h1>HTTP 403 Forbidden" . $content . "</h1>\r\n");
    }

    function header_404($content = '')
    {
        header2('Cache-Control: no-cache');
        header2($_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found', true, 404);

        exit("<h1>404 - Not Found" . $content . "</h1>\r\n");
    }

    function loadtime()
    {
        if (defined('MICROTIME') === true) {
            return number_format(microtime(true) - MICROTIME, 3);
        } else {
            return 0.000;
        }
    }

    function start_performance()
    {
        if (isset($GLOBALS['_PROFILE']) === false) {
            $GLOBALS['_PROFILE'] = new performance(time());
        }

        return $GLOBALS['_PROFILE'];
    }

    /**
     * 参数为0返回请求的完整URL
     * 参数为1返回请求的URL去掉参数
     * 参数为2返回请求的URL域名
     * @param type $isShowFullUri
     * @return string
     */
    function getUrl($isShowFullUri = 1)
    {
        //       $result = $GLOBALS['REQUEST']['protocol'] . '://';
        //      $result .= $_SERVER['HTTP_HOST'];
        //以下不需要，因为$_SERVER['HTTP_HOST']已包含可能的端口号
//    if (intval($_SERVER['SERVER_PORT']) != 80 && intval($_SERVER['SERVER_PORT']) != 443) {
//        $result .= ':' . $_SERVER["SERVER_PORT"];
//    }

        if ($isShowFullUri == 0) {
            $result = $result . $_SERVER["REQUEST_URI"]; //原始地址
        } elseif ($isShowFullUri == 1) {
            if (($pos = strpos($_SERVER["REQUEST_URI"], '?')) !== false) {
                $result = $result . substr($_SERVER["REQUEST_URI"], 0, $pos);
            } else {
                $result = $result . $_SERVER["REQUEST_URI"];
            }
        }

        return $result;
    }

    //用于前端显示的分页
    /**
     * 总记录数，每页条数 
     * @param type $totalRecordsNum
     * @param type $perPageNum
     */
    function getPageList1($totalRecordsNum, $perPageNum = DEFAULT_PER_PAGE)
    {
        $curPage = empty($_GET['curPage']) ? '1' : $_GET['curPage'];
        $totalPages = ceil($totalRecordsNum / $perPageNum);
        $url = getUrl(0);
        if (!strpos($url, '?')) {
            $url .= '?';
        } else {
            $url = str_replace(array("curPage=$curPage"), '', $url);
            $url = trim($url, '&') . '&';
        }

        /**
          <div class="laypage-main">
          <span class="laypage-curr">1</span>
          <a href="/jie/page/2/">2</a>
          <a href="/jie/page/3/">3</a>
          <a href="/jie/page/4/">4</a>
          <a href="/jie/page/5/">5</a>
          <span>…</span>
          <a href="/jie/page/148/" class="laypage-last" title="尾页">尾页</a>
          <a href="/jie/page/2/" class="laypage-next">下一页</a>
          </div>
         */
        $url = str_replace('&', '&amp;', $url);
        $html = '<div class="laypage-main">';

        if ($totalPages > 1) {
            $firstPage .= "<a href=\"{$url}curPage=1\">首页</a>";
            $endPage .= '<a href = "/jie/page/148/" class = "laypage-last" title = "尾页">尾页</a>';
        }

        if ($totalPages > 1) {
            for ($i = 1; $i < $totalPages; $i++) {
                if ($curPage == $i) {
                    $html .= '<span class="laypage-curr">1</span>';
                } else {
                    $html .= '  <a href="{$url}&curPage={$i}">' . $i . '</a>';
                }
            }
        } else {
            $html .= '   <span class = "laypage-curr">1</span>    uu<a href = "/jie/page/2/" class = "laypage-next">下一页</a>';
        }


        $html .= '</div>';
        return $html;
    }

//得到分页码
/*
    <div class="btn-group" >
    
                            <button type="button" class="btn btn-outline-secondary waves-effect waves-light">1</button>
                            <button type="button" class="btn btn-outline-secondary waves-effect waves-light">2</button>
    
                            <div class="btn-group" role="group">
                                <button id="btnGroupDrop1" type="button" class="btn btn-outline-secondary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    每页显示数 <i class="mdi mdi-chevron-down"></i>
                                </button>
                                <div class="dropdown-menu" aria-labelledby="btnGroupDrop1">
                                    <a class="dropdown-item" href="#">50</a>
                                    <a class="dropdown-item" href="#">100</a>
                                </div>
                            </div>
                        </div>
                        */
    function getPageList($totalRecordsNum, $perPage = DEFAULT_PER_PAGE, $style = 1, $visiblePageNum = 10)
    {
        $curPage = $_GET['curPage'];
        if (!isset($curPage)) {
            $curPage = 1;
        }
        $curRows = $_GET['rows'];

        $totalPages = ceil($totalRecordsNum / $perPage);
   //...=      $html = " <span class='pageList' >[$curPage/$totalPages] 总计{$totalRecordsNum}条记录   </span> <div id=\"pageList\" class=page> <ul class=\"pagination\">";
//<ul class="pagination"><li class="page-pre"><a href="#">上一页</a></li><li class="page-number active"><a href="#">1</a></li><li class="page-next"><a href="#">下一页</a></li></ul>
        $url = getUrl(0);
        if (!strpos($url, '?')) {
            $url .= '?';
        } else {
            $url = str_replace(array("curPage=$curPage","rows=$curRows"), '', $url);
 
            $url = trim($url, '&') . '&';
        }

        //bugfix: 遇到&reg_ip时&reg是html实体会被转义，所以应用&amp;表示&
        $url = str_replace('&', '&amp;', $url);

        if ($totalPages > 1) {
            // $firstPage = "<li class=page-pre prev><a href=\"{$url}curPage=1\">首页</a></li>";
            $firstPage = '<button type="button" class="btn btn-sm  btn-outline-secondary waves-effect waves-light" onclick="location.href=\''.$url.'curPage=1&rows='.$curRows.'\'">回到首页</button>'; 
        } else {
            // $firstPage = "<li class=\"page-pre\">首页</li>";
           // $firstPage = '<button type="button" class="btn btn-outline-secondary waves-effect waves-light">1</button>'; 

        }


        if ($totalPages > 1) {
            $endPage = "<li class=\"page-next\"><a href=\"{$url}curPage={$totalPages}\">翻至尾页</a></li>";
            $endPage = '<button type="button" class="btn btn-sm  btn-outline-secondary waves-effect waves-light" onclick="location.href=\''.$url.'curPage='.$totalPages.'\'  " >翻至尾页</button>'; 
        } else {
           // $endPage = '<button type="button" class="btn btn-outline-secondary waves-effect waves-light">尾页</button>'; 
        }

        if ($curPage < $totalPages) {
         //   $nextPage = "<li class=\"page-next\"><a href=\"{$url}curPage=" . ($curPage + 1) . "\">下一页</a></li>";
        } else {
        //    $nextPage = "<li class=\"page-next\"><a>下一页</a</li>";
        }

        if ($curPage > 1) {
          //  $prevPage = "<li class=\"page-pre prev \"><a href=\"{$url}curPage=" . ($curPage - 1) . "\">上一页</a></li>";
        } else {
          //  $prevPage = "<li class=\"page-pre\"><a>上一页</a></li>";
        }

        $counter = 0;
        if ($curPage > floor($visiblePageNum / 2)) {
            $i = $curPage - floor($visiblePageNum / 2);
        } else {
            $i = 1;
        }
        for (; $i < $curPage && $i > 0; $i++, $counter++) {
           // $html .= "<li class=\"page-number\"><a href=\"{$url}curPage=$i\">$i</a></li>";
            $html .= '<button type="button" class="btn btn-sm  btn-outline-secondary waves-effect waves-light"  onclick="location.href=\''.$url.'curPage='.$i.'\'" >'.$i.'</button>'; 
        }
       // $html .= "<li class=\"page-number active\"><span class=\"curPage current\">$curPage&nbsp;</span></li>";
        $html .='<button type="button" class="btn btn-sm  active  btn-outline-secondary waves-effect waves-light">'.$curPage.'</button>'; 
        for ($i = $curPage + 1; $i <= $totalPages && $counter + 1 < $visiblePageNum; $i++, $counter++) {
//logdump($i,$totalPages, $visiblePageNum);
           // $html .= "<li class=\"page-number\"><a href=\"{$url}curPage=$i\">$i</a>&nbsp;</li>";
            $html .= '<button type="button" class="btn btn-sm  btn-outline-secondary waves-effect waves-light" onclick="location.href=\''.$url.'curPage='.$i.'\'">'.$i.'</button>'; 

        }
        $html .='<div class="btn-group" role="group">
        <button id="btnGroupDrop1" type="button" class="btn  btn-sm btn-outline-secondary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            每页显示数 <i class="mdi mdi-chevron-down">30</i>
        </button>
        <div class="dropdown-menu" aria-labelledby="btnGroupDrop1">
            <a class="dropdown-item"   onclick="location.href=\''.$url.'curPage='.$curPage.'&rows=50\'" >50</a>
            <a class="dropdown-item"    onclick="location.href=\''.$url.'curPage='.$curPage.'&rows=100\'">100</a>
        </div>
    </div>'; 
        $html .= $prevPage . "&nbsp;" . $nextPage . "&nbsp;" . $firstPage . "&nbsp;" . $endPage . "</ul> </div>";

        return $html;
    }

    //分页 2
    /**
     *
     * @param type $totalRecordsNum 总条数
     * @param type $perPage   每页条数
     * @param type $visiblePageNum
     * @return type
     */
    function getPageList2($totalRecordsNum, $perPage = DEFAULT_PER_PAGE, $visiblePageNum = 10)
    {
        $curPage = $_GET['curPage'];
        if (!isset($curPage)) {
            $curPage = 1;
        }
        echo $totalPages = ceil($totalRecordsNum / $perPage); //总页数
        $url = getUrl(0);
        if (!strpos($url, '?')) {
            $url .= '?';
        } else {
            $url = str_replace(array("curPage=$curPage"), '', $url);
            $url = trim($url, '&') . '&';
        }

        //bugfix: 遇到&reg_ip时&reg是html实体会被转义，所以应用&amp;表示&
        $url = str_replace('&', '&amp;', $url);
        /*
          <li class="disabled"><span>«</span></li>
          <li class="active"><span>1</span></li>
          <li><a href="#1">2</a></li>
          <li><a href="#1">3</a></li>
          <li><a href="#1">4</a></li>
          <li><a href="#1">5</a></li>
          <li><a href="#1">6</a></li>
          <li><a href="#1">7</a></li>
          <li><a href="#1">8</a></li>
          <li class="disabled"><span>...</span></li>
          <li><a href="#!">14452</a></li>
          <li><a href="#!">14453</a></li>
          <li><a href="#!">»</a></li>
         */
        if ($curPage <= 1) {
            $html .= '  <li class="disabled"><span>«</span></li>';
            //      $html .= '  <li class="active"><span>1</span></li>';
        } else {
            $html .= '  <li><span>«</span></li>';
        }

        if ($totalPages > $visiblePageNum) {
            $tmp = $visiblePageNum;
            $html2 .= '  <li class="disabled"><span>...</span></li>           <li><a href="' . $url . 'curPage=' . $totalPages . '">' . $totalPages . '</a></li>';
        } else {
            $tmp = $totalPages;
            $html2 .= '';
        }
        for ($i = 1; $i <= $tmp; $i++, $counter++) {
            if ($curPage == $i) {
                $str1 = ' class="active"';
            } else {
                $str1 = '';
            }
            $html .= "<li  {$str1} ><a href=\"{$url}curPage=$i\">$i</a>&nbsp;</li>";
        }

        $html .= $html2;
        return $html;
    }

    /**
     *
     * @param String $string 原文
     * @param String $operation ENCODE或者DECODE，前者表示加密，后者表示解密
     * @param String $key   私钥
     * @param int $expiry   到期时间，单位秒，如1800表示半小时后到期，即使正确的密钥也无法解开
     * @return String 返回加密或者解密后的字符串
     */
    function authcode($string, $operation = 'DECODE', $key = '', $expiry = 0)
    {
        $ckey_length = 4;

        $key = md5($key ? $key : 'US_KEY');
        $keya = md5(substr($key, 0, 16));
        $keyb = md5(substr($key, 16, 16));
        $keyc = $ckey_length ? ( $operation == 'DECODE' ? substr($string, 0, $ckey_length) : substr(md5(microtime()), -$ckey_length) ) : ''; // '123456789' => microtime()

        $cryptkey = $keya . md5($keya . $keyc);
        $key_length = strlen($cryptkey);

        $string = $operation == 'DECODE' ? base64_decode(substr($string, $ckey_length)) : sprintf('%010d', $expiry ? $expiry + time() : 0) . substr(md5($string . $keyb), 0, 16) . $string;
        $string_length = strlen($string);

        $result = '';
        $box = range(0, 255);

        $rndkey = array();
        for ($i = 0; $i <= 255; $i++) {
            $rndkey[$i] = ord($cryptkey[$i % $key_length]);
        }

        for ($j = $i = 0; $i < 256; $i++) {
            $j = ( $j + $box[$i] + $rndkey[$i] ) % 256;
            $tmp = $box[$i];
            $box[$i] = $box[$j];
            $box[$j] = $tmp;
        }

        for ($a = $j = $i = 0; $i < $string_length; $i++) {
            $a = ( $a + 1 ) % 256;
            $j = ( $j + $box[$a] ) % 256;
            $tmp = $box[$a];
            $box[$a] = $box[$j];
            $box[$j] = $tmp;
            $result .= chr(ord($string[$i]) ^ ( $box[( $box[$a] + $box[$j] ) % 256] ));
        }

        if ($operation == 'DECODE') {
            if (( substr($result, 0, 10) == 0 || substr($result, 0, 10) - time() > 0 ) && substr($result, 10, 16) == substr(md5(substr($result, 26) . $keyb), 0, 16)) {
                return substr($result, 26);
            } else {
                return '';
            }
        } else {
            return $keyc . rtrim(base64_encode($result), '=');
        }
    }

    /**
     * 简单加解密函数，注意key值必须为纯数字
     * @param <string> $str
     * @param <int> $key
     * @return <string>
     */
    function encode($str, $key = 28)
    {
        $str = strval($str);
        for ($i = 0; $i < strlen($str); $i++) {
            $str[$i] = chr(ord($str[$i]) + $key);
        }

        return $str = rtrim(base64_encode($str), '=');
    }

    function decode($str, $key = 28)
    {
        $str = base64_decode($str);
        for ($i = 0; $i < strlen($str); $i++) {
            $str[$i] = chr(ord($str[$i]) - $key);
        }

        return $str;
    }

    /*     * **
     * 返回用户的浏览信息
     * return array
     */

    function userBrowse()
    {
        $result = $temp = $temp2 = array();
        $tem1 = get_browser();
        if (is_object($tem1)) {
            foreach ($tem1 as $key => $val) {
                $temp[$key] = $val;
            }
        }
        if (strpos($temp['browser'], 'Default')) { //非IE内核，可能会返回default
            $result['os'] = $temp['platform'];
            $result['browser'] = $temp['browser'] . $temp['version'];
            foreach ($temp as $key => $val) {
                $result['useragent'] .= $key . ":" . $val;
            }
            return $result;
        } else {
            $sy = $_SERVER['HTTP_USER_AGENT'];

            if (strpos($sy, 'Gecko/') != null) {            //fireFox
                preg_match("/Firefox\/(.*)/s", $sy, $out);
                $result['browser'] = "fireFox " . $out[1];
            } else if (strpos($sy, 'MSIE') != null) {
                preg_match("/MSIE\/(.*)/s", $sy, $out);
                $result['browser'] = "IE " . $out[1];
            } else if (strpos($sy, 'AppleWebKit/') != null) {
                preg_match("/Chrome\/(.*)/s", $sy, $out);
                $result['browser'] = "Chrome " . $out[1];
            } else if (strpos($sy, 'Presto/') != null) {
                preg_match("/Opera\/(.*)/s", $sy, $out);
                $result['browser'] = "OPERA " . $out[1];
            }
            if (stripos($sy, "NT 6.1"))
                $os = "Windows 7";
            elseif (stripos($sy, "NT 6.0"))
                $os = "Windows Vista";
            elseif (stripos($sy, "NT 5.1"))
                $os = "Windows XP";
            elseif (stripos($sy, "NT 5.2"))
                $os = "Windows Server 2003";
            elseif (stripos($sy, "NT 5"))
                $os = "Windows 2000";
            elseif (stripos($sy, "NT 4.9"))
                $os = "Windows ME";
            elseif (stripos($sy, "NT 4"))
                $os = "Windows NT 4.0";
            elseif (stripos($sy, "98"))
                $os = "Windows 98";
            elseif (stripos($sy, "95"))
                $os = "Windows 95";
            elseif (stripos($sy, "Mac"))
                $os = "Mac";
            elseif (stripos($sy, "Linux"))
                $os = "Linux";
            elseif (stripos($sy, "Unix"))
                $os = "Unix";
            elseif (stripos($sy, "FreeBSD"))
                $os = "FreeBSD";
            elseif (stripos($sy, "SunOS"))
                $os = "SunOS";
            elseif (stripos($sy, "BeOS"))
                $os = "BeOS";
            elseif (stripos($sy, "OS/2"))
                $os = "OS/2";
            elseif (stripos($sy, "PC"))
                $os = "Macintosh";
            elseif (stripos($sy, "AIX"))
                $os = "AIX";
            else
                $os = "未知操作系统";
            $result['os'] = $os;
            $result['useragent'] = $sy;
        }
        return $result;
    }

    /*     * *
     * 自定义错误页面，引用YAF接口，调用 YAF VIEW类
     * 现在是返回JSON信息 
     * 
     */

    function showMsg($msg, $msgType = 0)
    {
        if ($msgType == '1') {
            $array = array("result" => 'fail', 'code' => '-10001', 'msg' => $msg,
                'errno' => '1', 'errstr' => $msg);
        } else {
            $array = array("result" => 'success', 'code' => '0', 'msg' => $msg,
                'errno' => '0', 'errstr' => $msg);
        }
        die(json_encode($array));
    }

    /**
     * type=0 失败，1成功 
     * @param type $msg
     * @param type $msgType
     */
    function showMsgPage($msg, $url = '', $flash = '')
    {
        include_once("./templates/showmsgpage.html");
        die();
    }

    /** 中文截取数组
     * @version $Id: str_split.php 10381 2008-06-01 03:35:53Z pasamio $
     * @package utf8
     * @subpackage strings
     */
    function utf8_str_split($str, $split_len = 1)
    {
        if (!preg_match('/^[0-9]+$/', $split_len) || $split_len < 1)
            return FALSE;

        $len = mb_strlen($str, 'UTF-8');
        if ($len <= $split_len)
            return array($str);

        preg_match_all('/.{' . $split_len . '}|[^\x00]{1,' . $split_len . '}$/us', $str, $ar);

        return $ar[0];
    }

//取得LINUX 运行时间
    function sys_linux()
    {
        if (false === ($str = @file("/proc/uptime")))
            return false;
        $str = explode(" ", implode("", $str));
        $str = trim($str[0]);
        $min = $str / 60;
        $hours = $min / 60;
        $days = floor($hours / 24);
        $hours = floor($hours - ($days * 24));
        $min = floor($min - ($days * 60 * 24) - ($hours * 60));
        if ($days !== 0)
            $res['uptime'] = $days . "天";
        if ($hours !== 0)
            $res['uptime'] .= $hours . "小时";
        $res['uptime'] .= $min . "分钟";
        return$res;
    }

    //取得内存情况
    function getSystemMemInfo()
    {
        $fh = fopen('/proc/meminfo', 'r');
        $mem = 0;
        $tmp = '';
        while ($line = fgets($fh)) {
            $pieces = array();
            $tmp = explode(":", $line);
            if ($tmp[0] == 'MemFree') {
                $mem = trim($tmp[1]);
            }
        }
        fclose($fh);
        return $mem;
    }

    //显示话题时间，如果是30秒内，显示 刚刚，其它显示多少小时前 取整数 ，，--到昨天，之后按时间显示
    function formatShowTime($datetime)
    {

        $time = time() - strtotime($datetime);
        $rtime = date("m-d H:i", strtotime($datetime));
        $htime = date("H:i", strtotime($datetime));

        if ($time <= 60) {
            return '刚刚';
        }
        if ($time < 60 * 60) {
            $min = floor($time / 60);
            return $min . '分钟前';
        }
        if ($time < 60 * 60 * 24) {
            $h = floor($time / (60 * 60));
            return $h . '小时前 ' . $htime;
        }
        if ($time < 60 * 60 * 24 * 3) {
            $d = floor($time / (60 * 60 * 24));
            if ($d == 1)
                return '昨天 ' . $htime;
            else
                return '前天 ' . $htime;
        }
        return date("Y-m-d", strtotime($datetime));
    }

    /**
     * 返回 指定  KEY 的数组
     * @param type $array
     * @param type $key
     * @return type
     */
    function getArrayKey($array, $key)
    {
        if (!is_array($array)) {
            return array();
        }
        $new_arr = array();
        foreach ($array as $k => $v) {

            $new_arr[$v[$key]] = $v[$key];
        }
        return $new_arr;
    }

//记录系统日志，调试日志 所以叫dump嘛
    function logdump()
    {
        static $count = 0;
        $argsNum = func_num_args();
        $args = func_get_args();
        $str = '';
        if (extension_loaded('xdebug')) {
            $str .= "" . date('Y-m-d H:i:s') . " BEGIN DEBUG($count) at " . xdebug_call_class() . "::" . xdebug_call_function() . "() [" . str_replace(ROOT_PATH, '', xdebug_call_file()) . " " . xdebug_call_line() . "]\n";
        } else {
            $str .= date('Y-m-d H:i:s') . " Debug (no xdebug)\n";
        }

        for ($i = 0; $i < $argsNum; ++$i) {
            if (is_string($args[$i])) {
                $str .= $args[$i] . "\n";
            } else {
                $str .= var_export($args[$i], true) . "\n";
            }
        }

        $count++;
        $str .= "**************END DEBUG($count)**************";    //tofile会再加个换行符
        $log_file = LOG_DB;

        return file_put_contents($log_file, $str . PHP_EOL, LOCK_EX | FILE_APPEND);
    }


/**
     * 获得用户的真实IP地址
     *
     * @access  public
     * @return  string
     */
    function real_ip()
    {
        static $realip = NULL;

        if ($realip !== NULL) {
            return $realip;
        }

        if (isset($_SERVER)) {
            if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $arr = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);

                /* 取X-Forwarded-For中第一个非unknown的有效IP字符串 */
                foreach ($arr AS $ip) {
                    $ip = trim($ip);

                    if ($ip != 'unknown') {
                        $realip = $ip;

                        break;
                    }
                }
            } elseif (isset($_SERVER['HTTP_CLIENT_IP'])) {
                $realip = $_SERVER['HTTP_CLIENT_IP'];
            } else {
                if (isset($_SERVER['REMOTE_ADDR'])) {
                    $realip = $_SERVER['REMOTE_ADDR'];
                } else {
                    $realip = '0.0.0.0';
                }
            }
        } else {
            if (getenv('HTTP_X_FORWARDED_FOR')) {
                $realip = getenv('HTTP_X_FORWARDED_FOR');
            } elseif (getenv('HTTP_CLIENT_IP')) {
                $realip = getenv('HTTP_CLIENT_IP');
            } else {
                $realip = getenv('REMOTE_ADDR');
            }
        }

        preg_match("/[\d\.]{7,15}/", $realip, $onlineip);
        $realip = !empty($onlineip[0]) ? $onlineip[0] : '0.0.0.0';

        return $realip;
    }
    function sql_delete($str)
    {
        if (empty($str))
            return false;
        $str = preg_replace("/<(.*?)>/", "", $str);
        $str = str_replace("script", "", $str);
        $str = str_replace("select", "", $str);
        $str = str_replace("insert", "", $str);
        $str = str_replace("delete", "", $str);
        $str = str_replace("update", "", $str);
        return $str;
    }


class Upload
    {

        //文件上传保存路径
        protected $path = './upload/images/';
        //允许文件上传的后缀
        protected $allowSuffix = ['jpg', 'jpeg', 'gif', 'wbmp', 'png', 'zip'];
        //允许文件上传的 Mime 类型
        protected $allowMime = ['image/jpeg', 'image/gif', 'image/wbmp', 'image/png',
            'application/x-zip-compressed'];
        //允许文件上传的文件最大大小
        protected $maxSize = 2000000000;
        //是否启用随机名
        protected $isRandName = true;
        //加上文件前缀
        protected $prefix = 'lyear_';
        //自定义的错误号码和错误信息
        protected $errorNumber;
        protected $errorInfo;
        //文件的信息
        protected $oldName; //文件名
        protected $suffix; //文件后缀
        protected $size; //文件大小
        protected $mime; //文件 mime
        protected $tmpName; //文件临时路径
        protected $newName; //文件新名字

        public function __construct($arr = [])
        {
            foreach ($arr as $key => $value) {
                $this->setOption($key, $value);
            }
        }

        public function __get($name)
        {
            if ($name == 'errorNumber') {
                return $this->errorNumber;
            } else if ($name == 'errorInfo') {
                return $this->getErrorInfo();
            }
        }

        /**
         * 判断这个$key 是不是我的成员属性，如果是，则设置
         *
         * @param [type] $key
         * @param [type] $value
         * @return void
         */
        protected function setOption($key, $value)
        {
            //得到所有的成员属性
            $keys = array_keys(get_class_vars(__CLASS__));
            if (in_array($key, $keys)) {
                $this->$key = $value;
            }
        }

        /**
         * 文件上传函数
         * $key 就是你 input 框中的 name 属性值
         *
         * @param [type] $key
         * @return void
         */
        public function uploadFile($key)
        {
            //判断有没有设置路径  path
            if (empty($this->path)) {
                $this->setOption('errorNumber', -1);
                return false;
            }
            //判断该路径是否存在，是否可写
            if (!$this->check()) {
                $this->setOption('errorNumber', -2);
                return false;
            }
             //判断$_FILES 里面的 error 信息是否为 0，如果为 0，说明文件信息在服务器端可以直接获取，提取信息保存到成员属性中
            $error = $_FILES[$key]['error'];
            if ($error) {
                $this->setOption('errorNumber', $error);
                return false;
            } else {
                //提取文件相关信息并且保存到成员属性中
                $this->getFileInfo($key);
            }
            //判断文件的大小、mime、后缀是否符合
            if ($this->checkSize() !== true || $this->checkMime() !== true || $this->checkSuffix() !== true) {
                
                return false;
            }
            //得到新的文件名字
            $this->newName = $this->createNewName();
            //判断是否是上传文件，并且移动上传文件
            if (is_uploaded_file($this->tmpName)) {
                if (move_uploaded_file($this->tmpName, $this->path . $this->newName)) {
                    return $this->path . $this->newName;
                } else {
                    $this->setOption('errorNumber', -7);
                    return false;
                }
            } else {
                $this->setOption('errorNumber', -6);
                return false;
            }
        }

        /**
         * 得到文件的新名字
         *
         * @return void
         */
        protected function createNewName()
        {
            //判断是否使用随机名
            if ($this->isRandName) {
                $name = $this->prefix . uniqid() . '.' . $this->suffix;
            } else {
                $name = $this->prefix . $this->oldName;
            }
            return $name;
        }

        /**
         * 判断该路径是否存在，是否可写
         *
         * @return void
         */
        protected function check()
        {
            //文件夹不存在或者不是目录。创建文件夹
            if (!file_exists($this->path) || !is_dir($this->path)) {
                return mkdir($this->path, 0777, true);
            }
            //判断文件是否可写
            if (!is_writeable($this->path)) {
                return chmod($this->path, 0777);
            }
            return true;
        }

        /**
         * 提取文件相关信息并且保存到成员属性中
         *
         * @param [type] $key
         * @return void
         */
        protected function getFileInfo($key)
        {
            // 得到文件名字
            $this->oldName = $_FILES[$key]['name'];
            //得到文件的 mime 类型
            $this->mime = $_FILES[$key]['type'];
            //得到文件临时路径
            $this->tmpName = $_FILES[$key]['tmp_name'];
            //得到文件大小
            $this->size = $_FILES[$key]['size'];
            //得到文件后缀
            $this->suffix = pathinfo($this->oldName)['extension'];
        }

        /**
         * 判断文件大小
         *
         * @return void
         */
        protected function checkSize()
        {
            if ($this->size > $this->maxSize) {
                return "尺寸过大" . $this->size . ' 限制' . $this->maxSize;
            }
            return true;
        }

        /**
         * 判断文件的 mime 是否符合
         *
         * @return void
         */
        protected function checkMime()
        {
            if (!in_array($this->mime, $this->allowMime)) {
                return '上传文件MIME不符合' . $this->mime;
                
            }
            return true;
        }

        /**
         * 判断文件的后缀是否符合
         *
         * @return void
         */
        protected function checkSuffix()
        {

            if (!in_array(strtolower($this->suffix), $this->allowSuffix)) {
                return '文件后缀不匹配';
            }
            return true;
        }

        /**
         * 返回错误信息
         *
         * @return void
         */
        protected function getErrorInfo()
        {
            switch ($this->errorNumber) {
                case -1:
                    $str = '文件路径没有设置';
                    break;
                case -2:
                    $str = '文件路径不是目录或者没有权限';
                    break;
                case -3:
                    $str = '文件大小超过指定范围';
                    break;
                case -4:
                    $str = '文件 mime 类型不符合';
                    break;
                case -5:
                    $str = '文件后缀不符合';
                    break;
                case -6:
                    $str = '不是上传文件';
                    break;
                case -7:
                    $str = '文件上传失败';
                    break;
                case 1:
                    $str = '文件超出 php.ini 设置大小';
                    break;
                case 2:
                    $str = '文件超出 html 设置大小';
                    break;
                case 3:
                    $str = '文件部分上传';
                    break;
                case 4:
                    $str = '没有文件上传';
                    break;
                case 6:
                    $str = '找不到临时文件';
                    break;
                case 7:
                    $str = '文件写入失败';
                    break;
            }
            return $str;
        }

    }

?>