<?php

    /**
     *   
     */
    defined('IN_PRJ')or die('No permission resources.');

    class Configs
    {

        static public function setSession()
        {
            $id = session_id();
            $sql = "SELECT * FROM sessions WHERE session_id='" . $id . "' ";

            $row = $GLOBALS['db']->getRow($sql);
            if (empty($row)) {
                //没有，加入
                $sql = "insert into sessions(session_id,create_time,client_ip,admin_id)VALUES('" . $id . "','" .date("Y-m-d H:i:s") . "','". $_SERVER["REMOTE_ADDR"]."','".$GLOBALS['SESSION']['admin_id']."' )";
                $GLOBALS['db']->query($sql);
            } else {

                $sql = "UPDATE sessions set create_time ='" . date("Y-m-d H:i:s") . "'  WHERE session_id='" . $id . "' ";
                $GLOBALS['db']->query($sql);
            }
        }

        static public function getConfigs()
        {
            $data = array(); 
            $key = 'setting';
            $data =  $GLOBALS['redis']->get( $key); 
            if(!empty($data) && $data != false) {
                return json_decode($data,true);
            }
            $sql = "SELECT * FROM caipiao_setting WHERE 1 ";
            $result = $GLOBALS['db']->getAll($sql);
            if (!is_array($result)) {
                $result = [];
            }
            foreach ($result as $k => $v) {
                $data[$v['name']] = $v['value'];
            }
            $GLOBALS['redis']->set( $key,json_encode($data));
            return $data;
        }

        static public function update($key, $value)
        {
            $sql = "UPDATE configs set   value ='" . $value . "'  where    key='" . $key . "' ";
            $GLOBALS['db']->query($sql);
        }

        static public function updates($data)
        {
            foreach($data as $k =>$v) {

                $sql = "UPDATE configs set   value ='" . $v . "'  where    key='" . $k . "' ";
                $GLOBALS['db']->query($sql);

            }
            return true;
        }
        /**
         * 取得IP 限制 列表 
         * @return type
         */
        static public function getIps()
        {
             
        } 
    }

?>