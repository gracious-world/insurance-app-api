<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 首页控制器
 */
class indexController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }

    /**
     * 首页
     */
    public function indexAction()
    {
         
        //ip 判断是否受限
        if ($ips = configs::getIps()) {
            $ip = $_SERVER["REMOTE_ADDR"];
            foreach ($ips as $k => $v) {
                if ($v['ip_addr'] == $ip) {
                    die("当前 IP 已经禁止访问 ");
                }
            }
        }
        //初始数据 
        $lever_value = '0.00';//杠杆交易总量
        $Contract_transaction = '0.00'; //合约交易总量
        $total_deposit = '0.00';
        $total_member = $new_member = '0';

        $total_deposit = recharge::total_deposit('2'); 
        $total_member = users::memberCount('0','0'); 

        $this->getView()->assign('lever_value', $lever_value);
        $this->getView()->assign('Contract_transaction', $Contract_transaction);
        $this->getView()->assign('total_deposit', round($total_deposit['amounts']));
        $this->getView()->assign('total_member', $total_member['counts']);
        $this->getView()->assign('new_member', $new_member);

        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);

        $this->getView()->display("main.html");
    }



    //申请介绍页
    public function infoAction()
    {
        $id = $this->request->get('id');
        if (!isset($id) || !is_numeric($id) || $id == '') {
            die("非法访问");
        }

        $info = applys::getPromoItem($id);
        $this->getView()->assign('info', $info);
        $this->getView()->assign('config', $GLOBALS['configs']);

        $this->getView()->display("info.html");
    }

    function verifyCodeAction()
    {
        $string = "abcdefghijklmnopqrstuvwxyz1234567890";
        $str = "";
        for ($i = 0; $i < 4; $i++) {
            $pos = rand(0, 35);
            $str .= $string[$pos];
        }

        $GLOBALS['SESSION']['vercode'] = $str;

        $img_handle = Imagecreate(80, 20); //图片大小80X20
        $back_color = ImageColorAllocate($img_handle, 255, 255, 255); //背景颜色（白色）
        $txt_color = ImageColorAllocate($img_handle, 0, 0, 0); //文本颜色（黑色）
        //加入干扰线
        for ($i = 0; $i < 3; $i++) {
            $line = ImageColorAllocate($img_handle, rand(0, 255), rand(0, 255), rand(0, 255));
            Imageline($img_handle, rand(0, 15), rand(0, 15), rand(100, 150), rand(10, 50), $line);
        }
        //加入干扰象素
        for ($i = 0; $i < 200; $i++) {
            $randcolor = ImageColorallocate($img_handle, rand(0, 255), rand(0, 255), rand(0, 255));
            Imagesetpixel($img_handle, rand() % 100, rand() % 50, $randcolor);
        }
        Imagefill($img_handle, 0, 0, $back_color); //填充图片背景色
        ImageString($img_handle, 28, 10, 0, $str, $txt_color); //水平填充一行字符串
        ob_clean(); // ob_clean()清空输出缓存区
        header("Content-type: image/png"); //生成验证码图片
        Imagepng($img_handle); //显示图片
    }
    function logoutAction()
    {
        unset($GLOBALS['SESSION']);
        session_destroy();
        header("location:/index.php?c=login");
        die();
    }

    /**
     * 管理员列表
     */
    public function admin_listAction()
    {
        $this->getView()->assign('curFunction', __FUNCTION__);

        $admins = admins::getItems();

        $this->getView()->assign('admins', $admins);

        $this->getView()->display("admins.html");
    }

    /**
     *  Logs 表
     */

    public function sy_logsAction()
    {

        $this->getView()->assign('curFunction', __FUNCTION__);

        $admin_name = $this->request->get('admin_name');
        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');


        $logs = admins::getLogs($admin_name, $start_time, $end_time, $startPos);

        $this->getView()->assign('logs', $logs);

        $this->getView()->display("admin_logs.html");
    }
}