<?php

/**
 *  会员的相关数据
 * 包括会员主表，会员日志表，会员DATA表的操作
 */
defined('IN_PRJ') or die('No permission resources.');

class user
{

    static public function login($username, $pwd)
    {
        if (!$username || !$pwd) {
            return '必填项为空';
        }
        $sql = "SELECT * FROM caipiao_member WHERE     username = '" . $username . "'  ";

        if (!$row = $GLOBALS['db']->getRow($sql)) {
            return '没有这个会员';
        }
        if ($row['password'] != md5($pwd)) {
            return '用户密码不对';
        }
        // if ($row['status'] != '8') {
        //     return '会员已禁用';
        // }
        //加入会员日志
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        $data = array(
            "play_id" => $row['id'],
            "username" => $row['username'],
            "info" => 'login',
            "ip" => function_exists('real_ip') ? real_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''),
            "user_agent" => serialize($userAgent)
        );
        $GLOBALS['db']->insert('users_logs', $data);

        $logs = array(
            "userid" => $row['id'],
            'username' => $row['username'],
            'type' =>'login',
            'ip' =>real_ip(),
            'info' =>'登陆成功',
            'time' =>time()
        );
        $GLOBALS['db']->insert('caipiao_memberlog', $logs);


        //生成用户token
        // $token = $this->generateUserToken((int) $row['user_id']);
        $tmp = function_exists('getUserDeviceAndBrowser') ? getUserDeviceAndBrowser($userAgent) : array('device' => '未知');

        //将用户id , 时间，转为字符串 并存入redis   
        unset($data['user_agent'], $data['info'], $data['play_id']);
        $data['device'] = $tmp['device'];
        $data['time'] = time();
        $data['user_id'] = $row['id'];

        $token = base64_encode(json_encode($data));

        $key = 'user_token:' . $row['id'];
        // 先判断是否存在同样的key，如果存在就删除旧的
        if ($GLOBALS['redis']->exists($key)) {
            $GLOBALS['redis']->del($key);
        }
        // 设置新的token缓存
        $GLOBALS['redis']->setex($key, 18000, $token);
        
        // 更新会员表的 logintime 和 onlinetime
        $currentTime = time();
        $updateSql = "UPDATE caipiao_member SET logintime = " . $currentTime . ", onlinetime = " . $currentTime . " WHERE id = " . intval($row['id']);
        $GLOBALS['db']->query($updateSql);
        
        $row['token'] = $token;
        return $row;
    }

    static public function register($data,$realpassword ='')
    {
        // 检查用户名是否已存在
        $sql = "SELECT id FROM caipiao_member WHERE username='" . $GLOBALS['db']->escape_string($data['username']) . "' ";
        $row = $GLOBALS['db']->getRow($sql);
        if (!empty($row)) {
            return '该用户名已经注册';
        }


        $data['jinjijilu_id'] = 1;
        // 插入到 caipiao_member 表
        $user_id = $GLOBALS['db']->insert('caipiao_member', $data);
        if ($user_id) {

            // 加入会员日志
            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
            $data3 = array(
                "play_id" => $user_id,
                "username" => $data['username'],
                "info" => 'register',
                "ip" => function_exists('real_ip') ? real_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''),
                "user_agent" => serialize($userAgent)
            );
            $GLOBALS['db']->insert('users_logs', $data3);

            // 获取用户信息
            $u = $GLOBALS['db']->getRow("SELECT * FROM caipiao_member WHERE id=" . intval($user_id));
            if (!$u) {
                return '注册成功但获取用户信息失败';
            }
            $username = $data['username'];
             
            //加入待处理的casino_account 表
            // 准备 casino_account 表的数据
            $casinoData = array(
                'username' => $username, // 本地用户名
                'casino_username' => $username, // 外部平台用户名（默认与本地用户名相同）
                'realname' =>  $username,
                'password' =>  $realpassword,
                'paypwd' => isset($data['paypassword']) ?  ($data['paypassword']) : (isset($data['paypwd']) ? $data['paypwd'] : $realpassword), // 支付密码
                'source' => '本站', // 来源：web/api
                'status' => 0, // 0=待处理，2=已注册，3=注册失败 
            );
            
            // 插入到 casino_account 表
            $GLOBALS['db']->insert('casino_account', $casinoData);


            // 生成用户token（与登录逻辑保持一致）
            $tmp = function_exists('getUserDeviceAndBrowser') ? getUserDeviceAndBrowser($userAgent) : array('device' => '未知');
            $tokenData = array(
                "username" => $u['username'],
                "ip" => function_exists('real_ip') ? real_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''),
                "device" => $tmp['device'],
                "time" => time(),
                "user_id" => $u['id']
            );
            $token = base64_encode(json_encode($tokenData));

            $key = 'user_token:' . $u['id'];
            // 先判断是否存在同样的key，如果存在就删除旧的
            if ($GLOBALS['redis']->exists($key)) {
                $GLOBALS['redis']->del($key);
            }
            // 设置新的token缓存
            $GLOBALS['redis']->setex($key, 18000, $token);
            // 更新会员表的 logintime 和 onlinetime
            $currentTime = time();
            $updateSql = "UPDATE caipiao_member SET logintime = " . $currentTime . ", onlinetime = " . $currentTime . " WHERE id = " . intval($u['id']);
            $GLOBALS['db']->query($updateSql);
            
            $u['token'] = $token;
            return $u;
        }
        return '注册出错';
    }

    //将信息加入会员日志
    static public function addLogs($data)
    {
        if (!is_array($data)) {
            throw new exception('参数无效');
        }

        return $GLOBALS['db']->insert('users_logs', $data);
    }

    static public function getItemById($id)
    {
        if (empty($id)) {
            return FALSE;
        }
        $sql = "SELECT * FROM caipiao_member WHERE  id =" . intval($id);

        return $GLOBALS['db']->getRow($sql);
    }

    /**
     * 取得多个用户 
     * @param type $id
     * @return boolean
     */
    static public function getItemByIds($keys)
    {
        if (empty($keys) || !is_array($keys)) {
            return FALSE;
        }
        $keysInt = array_map('intval', $keys);
        $sql = "SELECT * FROM caipiao_member WHERE  id  in (" . implode(",", $keysInt) . ")";

        return $GLOBALS['db']->getAll($sql, 'id');
    }

    /**
     * 取得全部会员
     */
    static public function getUsers($account_number = '',    $extension_code = '', $level = '', $is_realname = '', $start_time = '', $end_time = '', $start = -1, $amount = DEFAULT_PER_PAGE)
    {
        $sql = "SELECT * FROM users WHERE 1 ";

        if ($account_number != '') {
            $sql .= " AND (account='" . $GLOBALS['db']->escape_string($account_number) . "' or username='" . $GLOBALS['db']->escape_string($account_number) . "' or phone ='" . $GLOBALS['db']->escape_string($account_number) . "'  or email='" . $GLOBALS['db']->escape_string($account_number) . "') ";
        }


        if ($extension_code != '') {
            $sql .= " AND extension_code <='" . $extension_code . "' ";
        }
        if ($is_realname != '') {
            $sql .= " AND is_realname ='" . $is_realname . "' ";
        }
        if ($level != '') {
            $sql .= " AND level ='" . $level . "' ";
        }
        if ($start_time != '') {
            $sql .= " AND time >='" . $start_time . "' ";
        }
        if ($end_time != '') {
            $sql .= " AND time <='" . $end_time . "' ";
        }
        $sql .= ' ORDER BY time  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }
        // echo $sql; 
        $lists = $GLOBALS['db']->getAll($sql);
        return $lists;
    }

    static public function getCountsUsers($account_number = '',    $extension_code = '', $level = '', $is_realname = '', $start_time = '', $end_time = '')
    {
        $sql = "SELECT count(*) as counts FROM caipiao_member WHERE 1 ";

        if ($account_number != '') {
            $sql .= " AND (account='" . $GLOBALS['db']->escape_string($account_number) . "' or username='" . $GLOBALS['db']->escape_string($account_number) . "' or phone ='" . $GLOBALS['db']->escape_string($account_number) . "'  or email='" . $GLOBALS['db']->escape_string($account_number) . "') ";
        }


        if ($extension_code != '') {
            $sql .= " AND extension_code <='" . $extension_code . "' ";
        }
        if ($is_realname != '') {
            $sql .= " AND is_realname ='" . $is_realname . "' ";
        }
        if ($level != '') {
            $sql .= " AND level ='" . $level . "' ";
        }
        if ($start_time != '') {
            $sql .= " AND time >='" . $start_time . "' ";
        }
        if ($end_time != '') {
            $sql .= " AND time <='" . $end_time . "' ";
        }

        // echo $sql; 
        $lists = $GLOBALS['db']->getRow($sql);
        return $lists;
    }
    // 取得认证用户名 
    static public function getRealUsers($username = '', $status = '', $start = -1, $amount = DEFAULT_PER_PAGE, $userIds = [])
    {
        $sql = "SELECT * FROM user_auth WHERE 1 ";

        // 如果提供了 user_id 列表，优先使用
        if (!empty($userIds) && is_array($userIds)) {
            $userIdsStr = implode(',', array_map('intval', $userIds));
            $sql .= " AND user_id IN (" . $userIdsStr . ") ";
        } elseif ($username != '') {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (realname='" . $usernameEscaped . "' OR id_card='" . $usernameEscaped . "') ";
            // 如果是数字，可能是 user_id
            if (is_numeric($username)) {
                $sql .= " OR user_id = " . intval($username) . " ";
            }
        }


        if ($status != '') {
            $sql .= " AND status  ='" . intval($status) . "' ";
        }
        $sql .= ' ORDER BY id  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }
        // echo $sql; 
        $lists = $GLOBALS['db']->getAll($sql);
        return $lists;
    }
    // 取得认证用户名数量
    static public function getCountRealUsers($username = '', $status = '', $userIds = [])
    {
        $sql = "SELECT count(id) as counts  FROM user_auth  WHERE 1 ";

        // 如果提供了 user_id 列表，优先使用
        if (!empty($userIds) && is_array($userIds)) {
            $userIdsStr = implode(',', array_map('intval', $userIds));
            $sql .= " AND user_id IN (" . $userIdsStr . ") ";
        } elseif ($username != '') {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (realname='" . $usernameEscaped . "' OR id_card='" . $usernameEscaped . "') ";
            // 如果是数字，可能是 user_id
            if (is_numeric($username)) {
                $sql .= " OR user_id = " . intval($username) . " ";
            }
        }


        if ($status != '') {
            $sql .= " AND status  ='" . intval($status) . "' ";
        }

        // echo $sql; 
        $row = $GLOBALS['db']->getRow($sql);
        return $row;
    }
    //取得用户账变  
    static public function getAccountLog($user_id = '', $username = '', $type = '', $currency_type = '', $sign = '', $create_time = '', $end_time = '', $start = -1, $amount = DEFAULT_PER_PAGE)
    {
        $sql = "SELECT r.*,u.account   FROM account_log  as r left join users as u on r.user_id = u.user_id  WHERE 1 ";

        if ($username != '') {
            $sql .= " AND (u.phone='" . $username . "' or u.account ='" . $username . "') ";
        }

        if ($user_id != '') {
            $sql .= " and r.user_id='" . $user_id . "' ";
        }

        if ($type != '') {
            $sql .= " AND r.type  ='" . $type . "' ";
        }
        if ($currency_type != '') {
            $sql .= " AND r.currency  ='" . $currency_type . "' ";
        }

        $sql .= ' ORDER BY r.id  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }
        // echo $sql; 
        $lists = $GLOBALS['db']->getAll($sql);
        return $lists;
    }
    static public function getAccountLogCounts($user_id = '', $username = '', $type = '', $currency_type = '', $sign = '', $create_time = '', $end_time = '')
    {
        $sql = "SELECT  count(r.id) as counts   FROM account_log  as r left join users as u on r.user_id = u.user_id  WHERE 1 ";

        if ($username != '') {
            $sql .= " AND (u.phone='" . $username . "' or u.account ='" . $username . "') ";
        }

        if ($user_id != '') {
            $sql .= " and r.user_id='" . $user_id . "' ";
        }

        if ($type != '') {
            $sql .= " AND r.type  ='" . $type . "' ";
        }
        if ($currency_type != '') {
            $sql .= " AND r.currency  ='" . $currency_type . "' ";
        }


        // echo $sql; 
        $row = $GLOBALS['db']->getRow($sql);
        return $row;
    }
    static public function addItem($data)
    {
        if (!is_array($data)) {
            throw new exception('参数无效');
        }

        if ($GLOBALS['db']->insert('plays', $data)) {
            return $GLOBALS['db']->insert_id();
        }
    }

    static public  function addStatisData($data)
    {
        if (!is_array($data)) {
            throw new exception('参数无效');
        }

        if ($GLOBALS['db']->insert('user_sts', $data)) {
            return $GLOBALS['db']->insert_id();
        }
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
        $sql = "UPDATE plays SET " . implode(',', $tmp) . " WHERE id =$id LIMIT 1";
        if (!$GLOBALS['db']->query($sql)) {
            return FALSE;
        }

        return $GLOBALS['db']->affected_rows();
    }

    static public function deleteItem($id, $flag = false)
    {
        if ($flag == TRUE) {
            $sql = "DELETE FROM users  WHERE user_id =" . intval($id);
        } else {
            $sql = " update  users  set  status =1   WHERE user_id =" . intval($id);
        }
        return $GLOBALS['db']->query($sql);
    }

    /**
     * 会员统计 、
     * 
     */
    static public function memberCount($type = '0', $agent_id = '0', $status = '', $create_time = '', $end_time = '')
    {
        $sql = "SELECT COUNT(*) AS counts FROM users WHERE 1 ";

        $data = $GLOBALS['db']->getRow($sql);
        return $data;
    }
}
