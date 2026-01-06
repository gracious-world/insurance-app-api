<?php

/**
 *  提币 模型
 */
defined('IN_PRJ') or die('No permission resources.');

class withdraw
{
    static public function getLists($trans_id = '',  $user_id = '', $status = '', $type = '', $create_time = '', $end_time = '',$start = -1, $amount = DEFAULT_PER_PAGE)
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




    // 取得最新充值  即未操作的要通知 - 无缓存 
    // setting  
    static public function getNewWithDrawToNotify()
    {

        $configs = configs::getConfigs();
        $end_time = time()-(86400*$configs['notNotifyDay']);

        $sql = "SELECT count(*) as counts   FROM users_wallet_out WHERE status=0   and create_time >='".  $end_time."'  ";
        $data =  $GLOBALS['db']->getRow($sql);
        if($data) {
            return $data['counts'];
        } else {
            return '0';
        }

    }




}

?>