<?php

    /**
     * mysqli实例驱动
     *
     */
    class Mysql
    {

        var $link_id = NULL;
        var $settings = '';
        var $charset = 'utf8';
        var $starttime = 0;
        var $version = '';
        var $dbhash = '';
        var $isTransactionInProgress = false;

        public function __construct($settings, $charset = 'utf8')
        {

            $this->parseSettings($settings);

            $this->charset = $charset;

            $this->connect(true);

//        if ($quiet_mode !== false)
//        {
//            $this->connect(true, $quiet_mode);
//        }
        }

        public function __destruct()
        {
            $this->close();
        }

        public function parseSettings($settings)
        {
            $this->settings = $settings;
        }

        public function connect($select_db = true)
        {
            $set = $this->settings;

            if (isset($set['port']) == false) {
                $set['port'] = '3306';
            }

            if (isset($set['dbname']) == false) {
                $set['dbname'] = '';
            }

            try {

                if ($select_db === true) {
                    $this->link_id = mysqli_connect($set['host'], $set['user'], $set['pwd'], $set['dbname'], $set['port']);
                } else {
                    $this->link_id = mysqli_connect($set['host'], $set['user'], $set['pwd'], '', $set['port']);
                }
                if ($this->link_id === false) {
                    logdump("[MYSQL] 不能连接数据库, HOST: " . $set['host'] . ':' . $set['port'] . ", USER: " . $set['user'] . ", 错误信息: " . mysqli_connect_error() . ", 错误代码: " . mysqli_connect_errno());
                    return false;
                }
            } catch (Exception $e) {
                throw new exception($e->getMessage());
            }
 
            $this->dbhash = md5($set['host'] . ':' . $set['port'] . $set['user'] . $set['pwd']);
            $this->version = mysqli_get_server_info($this->link_id);
            $this->starttime = time();

            /* 如果mysql 版本是 4.1+ 以上，需要对字符集进行初始化 */
            if ($this->version > '4.1') {
                mysqli_set_charset($this->link_id, $this->charset);
                /* 在 my.cnf 中已经声明，如果没有声明需要加入并更改以下代码 */
                /*
                  if ($this->version > '5.0.1')
                  {
                  mysqli_query($this->link_id, "SET sql_mode=''");
                  }
                 */
            }

            return true;
        }

        public function select_database($dbname)
        {
            if ($this->link_id === NULL) {
                $this->connect(false);
            }

            return mysqli_select_db($this->link_id, $dbname);
        }

        public function set_charset($charset)
        {
            /* 如果mysql 版本是 4.1+ 以上，需要对字符集进行初始化 */
            if ($this->version > '4.1') {
                if (in_array(strtolower($charset), array('gbk', 'big-5', 'big5', 'utf-8', 'utf8'))) {
                    $charset = str_replace('-', '', $charset);
                }
                mysqli_set_charset($this->link_id, $charset);
            }

            $this->charset = $charset;
        }

        public function fetch_array($query, $result_type = MYSQLI_ASSOC)
        {
            return mysqli_fetch_array($query, $result_type);
        }

        public function query($sql)
        {
            if ($this->link_id === NULL) {
                $this->connect();
            }

            /* 当当前的时间大于类初始化时间的时候 + 5s，自动执行 ping 这个自动重新连接操作 */
            if (time() > $this->starttime + 5) {
                if (mysqli_ping($this->link_id) === false) {
                    @mysqli_close($this->link_id);

                    $this->connect();
                }
            }

            $explain_time = microtime(true);

            if (!$query = mysqli_query($this->link_id, $sql)) {
                logdump("[MYSQL] $sql 执行出错, 错误信息: " . mysqli_error($this->link_id) . ", 错误代码: " . mysqli_errno($this->link_id));
                trigger_error("[MYSQL] $sql 执行出错, 错误信息: " . mysqli_error($this->link_id) . ", 错误代码: " . mysqli_errno($this->link_id), E_USER_ERROR);
            }

            $explain_time = microtime(true) - $explain_time;
            if ($explain_time > 0.100) {
                // 记慢查询
            }

            return $query;
        }

        public function affected_rows()
        {
            return mysqli_affected_rows($this->link_id);
        }

        public function error()
        {
            return mysqli_error($this->link_id);
        }

        public function errno()
        {
            return mysqli_errno($this->link_id);
        }

        public function result($query, $row)
        {
            return @mysqli_result($query, $row);
        }

        public function num_rows($query)
        {
            return mysqli_num_rows($query);
        }

        public function num_fields($query)
        {
            return mysqli_num_fields($query);
        }

        public function free_result($query)
        {
            return mysqli_free_result($query);
        }

        public function insert_id()
        {
            $id = (float) mysqli_insert_id($this->link_id);

            /* 在 mysqli 方式下，也许不需要了，请看 mysqli_insert_id 文档 */
            if ($id < 0) {
                $id = (float) $this->getOne('SELECT last_insert_id()');
            }

            return $id;
        }

        public function fetchRow($query)
        {
            return mysqli_fetch_assoc($query);
        }

        public function fetch_fields($query)
        {
            return mysqli_fetch_field($query);
        }

        public function version()
        {
            return $this->version;
        }

        public function ping()
        {
            return mysqli_ping($this->link_id);
        }

        public function escape_string($string)
        {
            if ($this->link_id === NULL) {
                $this->connect();
            }

            return mysqli_real_escape_string($this->link_id, $string);
        }

        public function close()
        {
            if ($this->link_id !== NULL) {
                $result = @mysqli_close($this->link_id);
            } else {
                $result = true;
            }

            $this->link_id = NULL;
            $this->settings = array();
            $this->charset = 'utf8';

            return $result;
        }

        public function getDesc($table, $all, $cache_time = 5)
        {
            static $table_desc = array();

            if (isset($table_desc[$this->settings][$table]) === true) {
                $field_descs = $table_desc[$this->settings][$table];
            } else {
                if ($cache_time > 0) {
                    $field_descs = xc_get('getdesc_' . $this->settings, $table);
                    if ($field_descs === false) {
                        $field_descs = $this->getAll('DESC ' . $table);
                        if ($field_descs !== false) {
                            xc_set('getdesc_' . $this->settings, $table, $field_descs, $cache_time);
                            $table_desc[$this->settings][$table] = $field_descs;
                        }
                    }
                } else {
                    $field_descs = $this->getAll('DESC ' . $table);
                    if ($field_descs !== false) {
                        $table_desc[$this->settings][$table] = $field_descs;
                    }
                }
            }

            if ($all === true) {
                return $field_descs;
            } else {
                $array = array();
                foreach ($field_descs AS $value) {
                    $array[] = $value['Field'];
                }

                return $array;
            }
        }

        public function getBestTableByStatus($tables, $cache_time = 5)
        {
            static $table_status = array();

            $compare_tables = $rows = $lengths = array();
            foreach ($tables AS $table => $setting) {
                if (isset($table_status[$setting]) === false) {
                    if ($cache_time > 0) {
                        $status = xc_get('getbesttable_', $setting);
                        if ($status === false) {
                            $set = @parse_url($setting);
                            dbserver_connect($setting);

                            $status = $this->getAll("SHOW TABLE STATUS FROM `" . $set['dbname'] . "`");
                            if ($status !== false) {
                                xc_set('getbesttable_', $setting, $status, $cache_time);
                                $table_status[$setting] = $status;
                            }
                        }
                    } else {
                        $set = @parse_url($setting);
                        dbserver_connect($setting);

                        $status = $this->getAll("SHOW TABLE STATUS FROM `" . $set['dbname'] . "`");
                        if ($status !== false) {
                            $table_status[$setting] = $status;
                        }
                    }
                }

                foreach ($status AS $value) {
                    if ($value['Name'] === $table) {
                        $rows[$table] = $value['Rows'];
                        $lengths[$table] = $value['Data_length'];

                        $compare_tables[$table] = $value;
                    }
                }
            }

            array_multisort($lengths, SORT_ASC, $rows, SORT_ASC, $compare_tables);

            return reset($compare_tables);
        }

        public function getOne($sql)
        {
            $sql = trim($sql . ' LIMIT 1');

            $res = $this->query($sql);
            if ($res !== false) {
                $row = mysqli_fetch_row($res);

                if ($row !== NULL) {
                    return $row[0];
                } else {
                    return '';
                }
            } else {
                return false;
            }
        }

        public function getAll($sql, $assocation = '')
        {
            $res = $this->query($sql);
            if ($res !== false) {
                $array = array();
                while ($row = mysqli_fetch_assoc($res)) {
                    if ($row === NULL) {
                        $array[] = array();
                    } else {
                        if ($assocation !== '') {
                            $array[$row[$assocation]] = $row;
                        } else {
                            $array[] = $row;
                        }
                    }
                }

                return $array;
            } else {
                return false;
            }
        }

        public function getRow($sql)
        {
            if (stripos($sql, ' LIMIT ') === false) {
                $sql = trim($sql . ' LIMIT 1');
            }

            $res = $this->query($sql);
            if ($res !== false) {
                $result = mysqli_fetch_assoc($res);
                if ($result === NULL) {
                    return array();
                } else {
                    return $result;
                }
            } else {
                return false;
            }
        }

        public function getCol($sql)
        {
            $res = $this->query($sql);
            if ($res !== false) {
                $array = array();
                while ($row = mysqli_fetch_row($res)) {
                    if ($row === NULL) {
                        $array[] = '';
                    } else {
                        $array[] = $row[0];
                    }
                }

                return $array;
            } else {
                return false;
            }
        }

        public function insert($tb, $data)
        {

            if (!is_array($data) || empty($data)) {
                throw new exception('[db]invalid_args');
            }
            // prevent sql inject
            $tmp = array();

            foreach ($data as $k => $v) {
                $tmp[] = mysqli_real_escape_string($this->link_id, $v);
            }


            $sql = "INSERT INTO $tb (`" . implode('`,`', array_keys($data)) . "`) VALUES ('" . implode("','", $tmp) . "')";
 
            
            //logdump($sql);
            if (!$this->query($sql)) { 
                return false;
            }

            return mysqli_insert_id($this->link_id);
        }

        /**
         * 批量插入 
         *  
         * @param string $table 要插入的表名 
         * @param array $inserts 要插入的数据，数据的key值最好为字段名.
         * @return boolen 
         */
        public function multiInsert($table, $inserts)
        {
            //取出第一个要保存的数据的key值来拼field 
            $fields = "`" . implode("`,`", array_keys(current($inserts))) . "`";

            //拼接要保存的值  
            foreach ($inserts as $insert) {
                $insert = array_map('addslashes', $insert); //使用addslashes，是避免在保存的值中出现' "这些会影响sql语句的情况。一般情况下，mysql设置为：转义后的值在保存到数据库后会自动反转义。  
                $values[] = "\"" . implode("\",\"", $insert) . "\"";  //拼接数据  
            }
            $valueStr = implode("),(", $values);    //把数组数据拼接成字符串  
            //注意要插入的数据可能已经存在  
            $sql = "INSERT IGNORE INTO $table ($fields) VALUES ($valueStr)";    //重点是使用IGNORE,即遇到失败的插入直接跳过，如，纪录己存在  

            return self::query($sql);   //自定义的一个数据插入方法  
        }

        public function __do_shutdown_check()
        {
            if ($this->isTransactionInProgress) {
                mysqli_rollback($this->link_id);
            }
        }

        public function startTransaction()
        {
            $bFlag = mysqli_autocommit($this->link_id, false);
            $this->isTransactionInProgress = true; // 有事务未被提交
            register_shutdown_function(array($this, "__do_shutdown_check"));
            return $bFlag;
        }

        /**
         * 回滚事务
         * @return BOOL
         */
        public function rollback()
        {
            $result = mysqli_rollback($this->link_id);
            mysqli_autocommit($this->link_id, true);
            $this->isTransactionInProgress = false;
            return $result;
        }

        /**
         * 提交事务
         * @return BOOL
         */
        public function commit()
        {
            $result = mysqli_commit($this->link_id);
            mysqli_autocommit($this->link_id, true);
            $this->isTransactionInProgress = false;
            return $result;
        }

        function dbCreatIn($item_list, $field_name = '')
        {
            if (!is_array($item_list)) {
                $item_list = explode(',', $item_list);
            }
            if (empty($item_list)) {
                return $field_name . " IN ('') ";
            }
            $item_list = array_unique($item_list);

            return $field_name . " IN ('" . implode("','", $item_list) . "') ";
        }

  
    }

?>