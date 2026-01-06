<?php
use Faker\Core\Number;

defined('IN_PRJ') or die('No permission resources.');

/**
 * 币种控制器
 * 币种分类 
 */
class currencyController extends BaseControllers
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
    public function categoryAction()
    {
        //取得币种列表
        $currencyCate = currency::getCategory('1');

        $this->getView()->assign('data', $currencyCate);
 
        $admin = admins::getItem($GLOBALS['SESSION']['admin_id']);
        $this->getView()->assign('config', $GLOBALS['configs']);
        $this->getView()->assign('admin', $admin);

        $this->getView()->assign('curAction', 'category');
        $this->getView()->assign('curMenu', 'currency');

        $this->getView()->display("currency_categorys.html");
    }


 

    public function editCurrencyAction()
    {
        $id = $this->request->get('id');

        $data  = currency::getCurrencyCateData($id);
        $this->getView()->assign('data', $data);

        $this->getView()->assign('curAction', 'editCurrency');
        $this->getView()->assign('curMenu', 'currency');
        
        $this->getView()->assign('curFunction', __FUNCTION__);
        $this->getView()->display("edit_currency.html");
    }

    public function addCurrencyAction() 
    {

        $this->getView()->assign('curAction', 'addCurrency');
        $this->getView()->assign('curMenu', 'currency');

 
        $this->getView()->display("add_currency.html");
    }
    /**
     * 操作开关 是否法币交易 
     */
    public function switch_legalAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        if ($id =='' || !is_numeric($id)) {
            die('0'); 
        }

        if($opt =='close') {
            $data['is_legal'] ='0';
        } elseif($opt =='open') {
            $data['is_legal'] ='1';
        }
        currency::updateItem($id,$data);
        die('1'); 

    }
    /**
     * 操作开关 是否杠杆交易 
     */
    public function switch_leverAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        if ($id =='' || !is_numeric($id)) {
            die('0'); 
        }

        if($opt =='close') {
            $data['is_lever'] ='0';
        } elseif($opt =='open') {
            $data['is_lever'] ='1';
        }
        currency::updateItem($id,$data);
        die('1'); 
    }
    /**
     * 操作开关 是否微交易 
     */
    public function switch_microAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        if ($id =='' || !is_numeric($id)) {
            die('0'); 
        }

        if($opt =='close') {
            $data['is_micro'] ='0';
        } elseif($opt =='open') {
            $data['is_micro'] ='1';
        }
        currency::updateItem($id,$data);
        die('1'); 
    }
    /**
     * 保险
     */
    public function switch_insurancableAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        if ($id =='' || !is_numeric($id)) {
            die('0'); 
        }

        if($opt =='cancel') {
            $data['insurancable'] ='0';
        } elseif($opt =='sure') {
            $data['insurancable'] ='1';
        }
        currency::updateItem($id,$data);
        die('1');  
    }
    /**
     * 显示 
     */
    public function switch_showAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        if ($id =='' || !is_numeric($id)) {
            die('0'); 
        }

        if($opt =='cancel') {
            $data['is_display'] ='0';
        } elseif($opt =='sure') {
            $data['is_display'] ='1';
        }
        currency::updateItem($id,$data);
        die('1'); 

    }
}