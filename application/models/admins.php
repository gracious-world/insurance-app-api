<?php

/**
 * 管理员表
 */
defined('IN_PRJ') or die('No permission resources.');

class admins
{

    static public function login($username, $pwd, $ga = '')
    {
        if (!$username || !$pwd) {
            return '必填项为空';
        }
        $sql = "SELECT * FROM admin_users WHERE username = '" . $GLOBALS['db']->escape_string($username) . "' LIMIT 1";

        if (!$row = $GLOBALS['db']->getRow($sql)) {
            return '没有这个账号';
        }

        if (!self::checkPassword($pwd, $row['password'])) {
            return '用户密码不对';
        }

        //加入会员日志
        $data = array(
            "admin_id" => $row['id'],
            "username" => $row['username'],
            "action" => 'login',
            "info" => json_encode(array("username" => $username, "pwd" => $pwd)),
            "ip" => $_SERVER['REMOTE_ADDR'],
            "user_agent" => serialize($_SERVER['HTTP_USER_AGENT'])
        );
        $GLOBALS['db']->insert('admins_logs', $data);
        return $row;
    }

    static public function getItem($admin_id)
    {
        if (!$admin_id || $admin_id <= 0) {
            return false;
        }
        $sql = "SELECT * FROM admin_users WHERE 1 ";
        if (is_numeric($admin_id) && strlen($admin_id) < 9) {
            $sql .= " and id='" . $admin_id . "' ";
        } else {
            $sql .= " and username ='" . $admin_id . "' ";
        }
        $res = $GLOBALS['db']->getRow($sql);
        return $res;
    }

    static  public function getLists($type = '')
    {
        $sql = "SELECT *  FROM  admin_users where 1 ";
        if ($type != '') {
            $sql .= " and type=" . $type;
        }
        $res = $GLOBALS['db']->getAll($sql);
        return $res;
    }

    static public function getRoleList()
    {
        $sql = "SELECT *  FROM  admin_role where 1 ";

        $res = $GLOBALS['db']->getAll($sql, 'id');
        return $res;
    }
    //取得管理员日志 
    static public function getLogs($username = '', $action = '', $ip = '', $create_time = '', $end_time = '')
    {
        $sql = "SELECT *  FROM  admins_logs where 1 ";

        if ($action != '') {
            $sql .= " and action='" . $action . "'";
        }

        $res = $GLOBALS['db']->getAll($sql);
        return $res;
    }


    //取得在线管理员
    static public function getSessions($is_admin = '1')
    {
        $sql = "SELECT * from sessions where 1  ";
        if ($is_admin == '1') {
            $sql .= " and  admin_id !='' ";
        }
        $res = $GLOBALS['db']->getAll($sql, 'admin_id');
        return $res;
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
        echo $sql = "UPDATE admin_users SET " . implode(',', $tmp) . " WHERE id =$id LIMIT 1";
        if (!$GLOBALS['db']->query($sql)) {
            return FALSE;
        }

        return $GLOBALS['db']->affected_rows();
    }

    static public function delSessionAdmin($id, $is_admin = '1')
    {
        if ($is_admin == '1') {

            $sql = "delete from sessions where admin_id='" . $id . "' ";
            return $GLOBALS['db']->affected_rows();
        } else {

            $sql = "delete from sessions where id='" . $id . "' ";
            return $GLOBALS['db']->affected_rows();
        }
    }
    private static function checkPassword($inputPwd, $storedPwd)
    {
        // 如果数据库里是明文
        if ($storedPwd === $inputPwd) {
            return true;
        }
        // 如果存的是 md5 + encrypt_value
        if (isset($GLOBALS['configs']['encrypt_value']) && $storedPwd === md5($inputPwd . $GLOBALS['configs']['encrypt_value'])) {
            return true;
        }
        // 如果使用 password_hash
        if (strlen($storedPwd) === 60 && str_starts_with($storedPwd, '$2y$')) {
            return password_verify($inputPwd, $storedPwd);
        }

        return false;
    }
}
