<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 财务控制器
 */
class finController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }

    //充币记录 
    public function changeAction()
    {
        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;
        $pay_type = $this->request->get('pay_type');
        $status = $this->request->get('status');
        $currency_id = $this->request->get('currency_id');

        $username = $this->request->get('username');
        $start_time = $this->request->get('start_time');
        $end_time = $this->request->get('end_time');
        //取得货币分类 
        $currencyCate = currency::getCategory(); 
        $this->getView()->assign('currencyCate', $currencyCate);

        $lists =  recharge::getLists($username  , $pay_type , $status , $currency_id  , $start_time , $end_time,$startPos); 
        $counts = recharge::getCountsLists($username  , $pay_type , $status , $currency_id  , $start_time , $end_time);

        $this->getView()->assign('lists', $lists);
        $this->getView()->assign('page', getPageList($counts['counts']));



        $this->getView()->assign('curAction', 'change');
        $this->getView()->assign('curMenu', 'fin');
        $this->getView()->display("changes.html");
    }


    //提币记录 
    public function withdrawAction()
    {

        $this->getView()->assign('curAction', 'withdraw');
        $this->getView()->assign('curMenu', 'fin');
        $this->getView()->display("withdraw.html");
    }

    //充值方式管理 - 钱包划转 -   手工地址 三方 
    public function paysAction()
    {

        $pay_types = pays::getPayTypes();
 
        $this->getView()->assign('pay_types',  $pay_types);

        $this->getView()->assign('curAction', 'pays');
        $this->getView()->assign('curMenu', 'fin');
        $this->getView()->display("pays.html");
    }
    /**
     * 操作开关  支付方式
     */
    public function optionPayTypeAction()
    {
        $act = $this->request->getPost('act');
        $id = $this->request->getPost('id');

        $status = $this->request->getPost('status');
        if($act =='opt') {
            if($status =='1') {
                pays::updatePayTypeItem($id,array("status" =>'1')); 
            }
            if($status =='0') {
                pays::updatePayTypeItem($id,array("status" =>'0')); 

            }
        }
        die('1'); 
    }
    // 三方账号设置 
    public function externalPaySettingAction()
    {

        $this->getView()->assign('curAction', 'externalPaySetting');
        $this->getView()->assign('curMenu', 'fin');
        $this->getView()->display("externalPaySetting.html");
    }
    //代付设置
    public function dafuAction()
    {

        $this->getView()->assign('curAction', 'dafu');
        $this->getView()->assign('curMenu', 'fin');
        $this->getView()->display("dafu.html");
    }
}