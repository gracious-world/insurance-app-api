<?php

    /**
     * 文件缓存类，
     * 当没开REDIS或MEMCHCAED时使用
     * BY KK
     * 2020-09-23
     *
     */
    class fileCache
    {

        private $cache_dir;
        private $encrypt_value;

        public function __construct($cache_dir = null)
        {

            if (!$cache_dir) {
                $this->cache_dir = CACHE_PATH;
            } else {
                $this->cache_dir = $cache_dir;
            }
             //判断目录是否可写的
            if (!is_dir($this->cache_dir) && mkdir($this->cache_dir, 0777, true) === false) {
                echo 'The current directory is not available';
                die();
            } else if (chmod($this->cache_dir, 0777) === false) {
                echo 'The current directory is not available';
                die();
            }
            if (!file_exists($this->cache_dir . '/main')) {
               // $main = serialize(array("1231313" => '1111111'));
                file_put_contents($this->cache_dir . '/main', '');
            }
            if (isset($GLOBALS['web_config']['encrypt_value']) && $GLOBALS['web_config']['encrypt_value'] != '') {
                $this->encrypt_value = $GLOBALS['web_config']['encrypt_value'];
            }
        }

        /*
         * 设置值
         * $ext_time 是文件存在时间
         * SET  和 ADD 区别在于，SET 不存在就增加，存在就替换，ADD是追加
         */

        public function set($key, $data, $ext_time = '0')
        {
    
            //按 KEY + 加密值  生成文件
            $fileName = md5($key . $this->encrypt_value);
            file_put_contents($this->cache_dir . '/' . $fileName, serialize($data));
            if ($ext_time > 0) {
                 $this->refreshTime($key, $ext_time);
            }
        }

        /**
         * ADD  是追加 
         * @param type $key
         * @param type $data
         */
        public function add($key, $data)
        {
             //按 KEY + 加密值  生成文件
            $fileName = md5($key . $this->encrypt_value);
            file_put_contents($this->cache_dir . '/' . $fileName, serialize($data), FILE_APPEND);
        }

        /**
         * 取得缓存数据，后序列化
         * @param type $key
         */
        public function get($key)
        {
            $fileName = md5($key . $this->encrypt_value);

            if (!file_exists($this->cache_dir . '/' . $fileName)) {
                return false;
            }
            //检查文件是否过期 ，过期同样待删除
            $fd = file_get_contents($this->cache_dir . '/main');
            $array = unserialize($fd);
    
            //查找 当前文件KEY ,如果超时就删除
            if (!empty($array[$key]) && (time() > $array[$key])) {
                unlink($this->cache_dir . '/' . $fileName);
                return false;
            }
             $result = file_get_contents($this->cache_dir . '/' . $fileName);
            if ($result) {
                return unserialize($result);
            }
            return false;
        }

        /**
         * 刷新 文件 时间
         * @param type $key
         * @param type $time 秒数
         * 时间为 当前时间加time 
         */
        public function refreshTime($key, $time)
        {
            $fd = file_get_contents($this->cache_dir . '/main');
            $array = unserialize($fd);
            $array[$key] = time() + $time;
            file_put_contents($this->cache_dir . '/main', serialize($array));
        }

        public function __destruct()
        {
            
        }

    }

?>