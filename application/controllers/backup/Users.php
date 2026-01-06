<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 会员表 
 * 
 */
class usersController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }
  

    //查看单个用户
    public function viewUserAction()
    {
        $uid = $this->request->get('uid');
        $data = users::getItemById($uid);
        
        $this->getView()->assign('data', $data);

    
        $this->getView()->assign('curAction', 'viewUser');
        $this->getView()->assign('curMenu', 'users');


        $this->getView()->display("viewUser.html");
    }
    //新加会员
    public function add_userAction()
    {
        $this->getView()->display("add_user.html");

    }
    // 会员列表
    public function userListAction()
    {
        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;

        $account_number = $this->request->get('account_number');
        $extension_code = $this->request->get('extension_code');
        $level = $this->request->get('level');
        $is_realname = $this->request->get('is_realname');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');

        $lists = users::getUsers($account_number,$extension_code,$level,$is_realname,$start_time,$end_time, $startPos);
        $counts = users::getCountsUsers($account_number,$extension_code,$level,$is_realname,$start_time,$end_time );

        $this->getView()->assign('lists', $lists);
        $this->getView()->assign('page', getPageList($counts['counts']));
        $this->getView()->assign('account_number', $account_number);
        $this->getView()->assign('extension_code',$extension_code);
        $this->getView()->assign('level', $level);
        $this->getView()->assign('is_realname', $is_realname);
        $this->getView()->assign('start_time', $start_time);
        $this->getView()->assign('end_time', $end_time);

        $this->getView()->assign('curAction', 'lists');
        $this->getView()->assign('curMenu', 'users');

        $this->getView()->display("userList.html");
    }
    //实名认证列表
    
    public function userRealAction()
    {        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;

        $username = $this->request->get('username');
        $status = $this->request->get('status');

        $lists = users::getRealUsers($username,$status, $startPos);
        $counts = users::getCountRealUsers($username,$status);

        $this->getView()->assign('lists', $lists);
        $this->getView()->assign('page', getPageList($counts['counts']));

        $this->getView()->assign('curAction', 'userReal');
        $this->getView()->assign('curMenu', 'users');

        $this->getView()->display("userReal.html");
    }
    // 账变 记录 
    public function accountChangeAction()
    {        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;

        $lists = users::getAccountLog($user_id,$username,$type,$currency_type,$sign,$create_time,$end_time,$startPos);
        $counts = users::getAccountLogCounts();
 
        $this->getView()->assign('lists', $lists);
        $this->getView()->assign('page', getPageList($counts['counts']));

        $this->getView()->assign('curAction', 'accountChange');
        $this->getView()->assign('curMenu', 'users');

        $this->getView()->display("accountChange.html");
    }
     // 会员日志 
     public function userLogsAction()
     {
         
         $this->getView()->assign('lists', $lists);

         $this->getView()->assign('curAction', 'userLogs');
         $this->getView()->assign('curMenu', 'users');
 
         $this->getView()->display("userLogs.html");
     }
     
     // 用户风险汇总 
     public function hazardAction()
     {
         
         $this->getView()->assign('lists', $lists);

         $this->getView()->assign('curAction', 'hazard');
         $this->getView()->assign('curMenu', 'users');

         $this->getView()->display("user_hazard.html");
     }

     //用户 钱包地址 
     public function walletAction()
     {
        $this->getView()->assign('lists', $lists);
        $this->getView()->assign('curAction', 'wallet'); 

        $this->getView()->display("user_wallet.html");
     }


}
