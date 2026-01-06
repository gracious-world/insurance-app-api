<?php

/**
 *   货币 控制 器  
 */
defined('IN_PRJ') or die('No permission resources.');

class currency
{
    //取得货币分类 - 带缓存  
    static public function getCategory($is_noCache ='0')
    {
        $key = 'currencyCate';
        $data = $GLOBALS['redis'] ->get($key);
        if($data) {
            if($is_noCache !='1') {
                return json_decode($data,true); 
            } 
        }
    


        $sql ="SELECT * FROM `currency` ";
        $data  =  $GLOBALS['db']->getAll($sql, 'id');
        $GLOBALS['redis'] ->set($key,json_encode($data));
        //print_r(serialize($data)); die(); 
        return $data; 

    }

    static public function getCurrencyCateData($id)
    {
        if (!is_numeric($id)) {
            throw new exception('参数无效');
        }
        $sql ="SELECT * FROM currency WHERE id='".$id."' ";
        $row = $GLOBALS['db']->getRow($sql);
        return $row;
    }


    static public function updateItem($id, $data)
    {
        if (!is_numeric($id)) {
            throw new exception('参数无效');
        }

        $tmp = array();
        foreach ($data as $k => $v) {
            $tmp[] = "`$k`='" . $GLOBALS['db']->escape_string($v) . "'";
        }
        echo $sql = "UPDATE currency SET " . implode(',', $tmp) . " WHERE id =$id LIMIT 1";
        if (!$GLOBALS['db']->query($sql)) {
            return FALSE;
        }

        return $GLOBALS['db']->affected_rows();
    }

}

?>