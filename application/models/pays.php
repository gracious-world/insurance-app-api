<?php

    /**
     *   支付相关的配置 
     */
    defined('IN_PRJ')or die('No permission resources.');

    class pays
    {

        static public function getPayTypes()
        {
           $sql ="SELECT * from  pay_type";
           return $GLOBALS['db']->getAll($sql);
        } 

        static public function updatePayTypeItem($id, $data)
        {
            if (!is_numeric($id)) {
                throw new exception('参数无效');
            }
    
            $tmp = array();
            foreach ($data as $k => $v) {
                $tmp[] = "`$k`='" . $GLOBALS['db']->escape_string($v) . "'";
            }
            $sql = "UPDATE pay_type SET " . implode(',', $tmp) . " WHERE id =$id LIMIT 1";
            if (!$GLOBALS['db']->query($sql)) {
                return FALSE;
            }
    
            return $GLOBALS['db']->affected_rows();
        }
    
    }

?>