<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 插针管理
 * 杠杆插针和币币插针
 */
class pinController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }
  

    //杠杆交易插针 
    public function lever_pinAction()
    {

        $startPos = ($this->request->get('curPage', 1) - 1) * DEFAULT_PER_PAGE;
        if($this->request->get('curPage')) {
            
        }
        $lists = needle::getLists('','','','','',$startPos);
        $counts = needle::getCountLists();

        $this->getView()->assign('curAction', 'lever_pin');
        $this->getView()->assign('curMenu', 'trans');
        $this->getView()->assign('lists', $lists);

        $this->getView()->assign('page', getPageList($counts['counts']));


        $this->getView()->display("lever_pin.html");
    }

    // 删除 插针
    public function del_pinAction()
    {
        $id = $this->request->getPost('id');
        needle::deleteItem($id);
        die('1');
        
    }

    // //币币 交易插针 
    // public function legal_pinAction()
    // {
    //     $this->getView()->assign('curAction', 'legal_pin');
    //     $this->getView()->assign('curMenu', 'trans');
    //     $this->getView()->assign('lists', $lists);



    //     $this->getView()->display("legal_pin.html");
    // }

 
}
