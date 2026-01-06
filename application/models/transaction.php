<?php

/**
 *   交易 控制 器  
 */
defined('IN_PRJ') or die('No permission resources.');

class transaction
{
    //取得 杠杆交易 列表  带条件
    static public function getLeverLists($trans_id = '',  $user_id = '', $status = '', $type = '', $create_time = '', $end_time = '',$start = -1, $amount = DEFAULT_PER_PAGE)
    {

        $sql = "SELECT * FROM `lever_transaction` WHERE 1  ";
        if ($trans_id != '') {
            $sql .= " and HashID='" . $trans_id . "' ";
        }
        if ($type != '') {
            $sql .= " and type='" . $type . "' ";
        }
        if ($user_id != '') {
            if(is_numeric($user_id) && strlen($user_id) <9) {
                $sql .= " and user_id='" . $user_id . "' ";
            } else {
                $sql .=" and username ='".$user_id."' "; 
            }
        }
        if ($create_time != '') {
            $sql .= " and create_time >='" . $create_time . "' ";
        }
        if ($end_time != '') {
            $sql .= " and end_time <='" . $end_time . "' ";
        }
        if ($status != '') {
            $sql .= " and status  ='" . $status . "' ";
        }

        $sql .= ' ORDER BY create_time  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }

        $data = $GLOBALS['db']->getAll($sql, 'HashID');

        return $data;
    }




    static public function getLeverItem($id)
    {
 
        $sql = "SELECT * FROM lever_transaction WHERE 1 ";
        if(is_numeric($id)) {
            $sql .=" and  id =" . $id;
        } else {
            $sql .=" and HashID='".$id."' "; 
        }
 
        return $GLOBALS['db']->getRow($sql);

    }




}

?>