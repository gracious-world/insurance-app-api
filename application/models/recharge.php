<?php

/**
 *  充值模型
 */
defined('IN_PRJ') or die('No permission resources.');

class recharge
{
    static public function getLists($user_id = '', $pay_type='', $status = '', $currency_id = '', $create_time = '', $end_time = '',$start = -1, $amount = DEFAULT_PER_PAGE)
    {

        $sql = "SELECT * FROM `recharge_record` WHERE 1  ";
    
        if ($currency_id != '') {
            $sql .= " and coin_id='" . intval($currency_id) . "' ";
        }
        if ($user_id != '') {
            if(is_numeric($user_id) && strlen($user_id) <9) {
                $sql .= " and user_id='" . intval($user_id) . "' ";
            } else {
                $sql .=" and username ='".$GLOBALS['db']->escape_string($user_id)."' "; 
            }
        } 
        if ($pay_type != '') {
            $sql .= " and recharge_channel='" . $GLOBALS['db']->escape_string($pay_type) . "' ";
        }

        if ($create_time != '') {
            $sql .= " and created_at >='" . $create_time . "' ";
        }
        if ($end_time != '') {
            $sql .= " and created_at <='" . $end_time . "' ";
        }
        if ($status !== '') {
            $sql .= " and status='" . intval($status) . "' ";
        }

        $sql .= ' ORDER BY created_at DESC';
        if ($start > -1) {
            $sql .= " LIMIT " . intval($start) . ", " . intval($amount);
        }

        $data = $GLOBALS['db']->getAll($sql);

        return $data;
    }
 

    static public function getCountsLists($user_id = '', $pay_type='', $status = '', $currency_id = '', $create_time = '', $end_time = '' )
    {

        $sql = "SELECT count(*) as counts FROM `recharge_record` WHERE 1  ";
    
        if ($currency_id != '') {
            $sql .= " and coin_id='" . intval($currency_id) . "' ";
        }
        if ($user_id != '') {
            if(is_numeric($user_id) && strlen($user_id) <9) {
                $sql .= " and user_id='" . intval($user_id) . "' ";
            } else {
                $sql .=" and username ='".$GLOBALS['db']->escape_string($user_id)."' "; 
            }
        } 
        if ($pay_type != '') {
            $sql .= " and recharge_channel='" . $GLOBALS['db']->escape_string($pay_type) . "' ";
        }

        if ($create_time != '') {
            $sql .= " and created_at >='" . $create_time . "' ";
        }
        if ($end_time != '') {
            $sql .= " and created_at <='" . $end_time . "' ";
        }
        if ($status !== '') {
            $sql .= " and status='" . intval($status) . "' ";
        }

      
        $data = $GLOBALS['db']->getRow($sql);

        return $data;
    }


    // 取得最新充值  即未操作的要通知 - 无缓存 
    // setting  
    static public function getNewRechargeToNotify()
    {

        $configs = configs::getConfigs();
        $days = isset($configs['notNotifyDay']) ? (int)$configs['notNotifyDay'] : 1;
        $startTime = time() - (86400 * $days);

        $sql = "SELECT count(*) as counts FROM `recharge_record` WHERE status=0 AND created_at >= '". date("Y-m-d H:i:s", $startTime)."'  ";
        $data =  $GLOBALS['db']->getRow($sql);
        if($data) {
            return (int)$data['counts'];
        } else {
            return 0;
        }

    }

    //取得总存款量
    static public function total_deposit($status ='', $create_time='',$end_time='')
    {
        
        $sql = "SELECT count(*) as counts, IFNULL(sum(amount),0) as amounts FROM `recharge_record` WHERE 1  ";
        if($status !== '') {
            $sql .=" and status='".intval($status)."' ";
        }
        if($create_time !='') {
            $sql .=" and created_at >='".$create_time."' ";
        }
        if($end_time !='') {
            $sql .=" and created_at <='".$end_time."' ";
        }

        $data =  $GLOBALS['db']->getRow($sql);
        return $data;
    }




}

?>