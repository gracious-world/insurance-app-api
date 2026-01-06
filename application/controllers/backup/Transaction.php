<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 交易控制器
 * 币币交易 
 * 杠杆交易
 * 秒合约
 * 质押订单
 */
class transactionController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }

    }

    // 杠杆交易列表

    public function leverAction()
    {
        $HashID = $this->request->get('HashID');
        $username = $this->request->get('username');
        $status = $this->request->get('status');
        $type = $this->request->get('type');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');

        // 取得 列表 
        $currencyCate = currency::getCategory();
        $this->getView()->assign('currencyCate', $currencyCate);

        //  $start = -1,  DEFAULT_PER_PAGE 
        $data = transaction::getLeverLists($HashID, $username, $status, $type, $start_time, $end_time);
        $this->getView()->assign('lists', $data);

        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);
        $this->getView()->assign('curAction', 'lever');
        $this->getView()->assign('curMenu', 'trans');

        $this->getView()->assign('start_time', $start_time);
        $this->getView()->assign('type', $type);
        $this->getView()->assign('status', $status);
        $this->getView()->assign('username', $username);
        $this->getView()->assign('HashID', $HashID);
        $this->getView()->assign('end_time', $end_time);

        $this->getView()->display("lever_lists.html");
    }

    //查看单个交易单 
    public function viewleverAction()
    {
        $tid = $this->request->get('tid');
        $data = transaction::getLeverItem($tid);
        $currencyCate = currency::getCategory();
        $this->getView()->assign('currencyCate', $currencyCate);

        $singleUser = users::getItemById($data['user_id']);

        $this->getView()->assign('data', $data);
        $this->getView()->assign('singleUser', $singleUser);
        $this->getView()->assign('curAction', 'viewlever');
        $this->getView()->assign('curMenu', 'trans');

        $this->getView()->display("viewLever.html");
    }

    //  币币交易
    public function legalAction()
    {
        $HashID = $this->request->get('HashID');
        $username = $this->request->get('username');
        $status = $this->request->get('status');
        $type = $this->request->get('type');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');

        // 取得 列表 
        $currencyCate = currency::getCategory();
        $this->getView()->assign('currencyCate', $currencyCate);

        $data = transaction::getLeverLists($HashID, $username, $status, $type, $start_time, $end_time);
        $this->getView()->assign('lists', $data);

        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);

        $this->getView()->assign('curAction', 'legal');
        $this->getView()->assign('curMenu', 'trans');

        $this->getView()->display("legal_lists.html");
    }
    // 秒合约交易 
    public function microAction()
    {
        $HashID = $this->request->get('HashID');
        $username = $this->request->get('username');
        $status = $this->request->get('status');
        $type = $this->request->get('type');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');

        // 取得 列表 
        $currencyCate = currency::getCategory();
        $this->getView()->assign('currencyCate', $currencyCate);

        $data = transaction::getLeverLists($HashID, $username, $status, $type, $start_time, $end_time);
        $this->getView()->assign('lists', $data);

        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);

        $this->getView()->assign('curAction', 'micro');
        $this->getView()->assign('curMenu', 'trans');

        $this->getView()->display("micro_lists.html");

    }

    //质押订单
    public function pledgeAction() 
    {
        $HashID = $this->request->get('HashID');
        $username = $this->request->get('username');
        $status = $this->request->get('status');
        $type = $this->request->get('type');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');

        // 取得 列表 
        $currencyCate = currency::getCategory();
        $this->getView()->assign('currencyCate', $currencyCate);

        $data = transaction::getLeverLists($HashID, $username, $status, $type, $start_time, $end_time);
        $this->getView()->assign('lists', $data);

        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);

        $this->getView()->assign('curAction', 'pledge');
        $this->getView()->assign('curMenu', 'trans');

        $this->getView()->display("pledge_lists.html");

    }

    // pledgeconfigAction   质押配置，也是列表先 
    public function pledgeconfigAction()
    {
            // 取得 列表 
            $currencyCate = currency::getCategory();
            $this->getView()->assign('currencyCate', $currencyCate);
    
            $data = transaction::getLeverLists($HashID, $username, $status, $type, $start_time, $end_time);
            $this->getView()->assign('lists', $data);
    
            $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
            $this->getView()->assign('config', $GLOBALS['configs']);
            $this->getView()->assign('admin', $admin);
    
            $this->getView()->assign('curAction', 'pledgeconfig');
            $this->getView()->assign('curMenu', 'trans');
    
            $this->getView()->display("pledgeconfig.html");
    
    }

 


}