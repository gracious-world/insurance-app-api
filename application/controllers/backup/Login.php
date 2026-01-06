<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * denglu控制器
 * 
 */
class loginController extends BaseControllers
{

    public function init()
    {

        parent::init();
    }

    /**
     * 首页
     */
    public function indexAction()
    {
 
        $verify = $this->request->getPost('verify');
 
        if (!$verify) {
            // 登陆界面
            $time = time();
            $md5str = md5($time . $GLOBALS['configs']['encrypt_value']);

            $this->getView()->assign('md5str', $md5str);
            $this->getView()->assign('time', $time);
            $this->getView()->display("login.html");
        } else {
            $time = $this->request->getPost('time');
            $md5str = $this->request->getPost('md5str');
            $admin_name = $this->request->getPost('admin_name');
            $password = $this->request->getPost('password');
            $area = $this->request->getPost('area');

            if (empty($admin_name) || empty($password)) {
                die(json_encode(array("code" => '2', 'msg' => '用户名或密码为空')));
            }
            if ($md5str != md5($time . $GLOBALS['configs']['encrypt_value'])) {
                die(json_encode(array("code" => '2', 'msg' => '验证过期')));
            }
            /*
                $vCode = $this->request->getPost('vCode');
                if ($vCode != $GLOBALS['SESSION']['vercode']) {
                    die(json_encode(array("code" => '2', 'msg' => '验证码不正确')));
                }
                */
            // 普通登陆 - 调用 users 类
            $result = admins::login($admin_name, $password,$ga);

            if (!is_array($result)) {
                die(json_encode(array('code' => 3, 'msg' => $result)));
            }
            // 
            if ($result['group_id'] > 99) {
                die(json_encode(array('code' => 3, 'msg' => '您不是管理员，无权限进入后台')));
            }
            //登录信息写入session

            $GLOBALS['SESSION']['admin_id'] = $result['id'];
            $GLOBALS['SESSION']['admin_name'] = $result['username'];
            $GLOBALS['SESSION']['role_id'] = $result['role_id'];
            //判断是不是syadmin 
            $go_url ='index.php?c=index';
            if ($admin_name  == $GLOBALS['configs']['default_admin'] && $area == '') {
                // 让其进入到管理面板
                $go_url = '/main.php'; //按前缀或域名 
            }  
   
            die(json_encode(array('code' => 0, 'msg' => '登陆系统成功', 'go_url' => $go_url)));
        }
    }


 
}
