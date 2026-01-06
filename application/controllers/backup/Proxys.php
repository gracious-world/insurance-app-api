<?php

defined('IN_PRJ') or die('No permission resources.');

 
class proxysController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }
  

     public function proxy_listAction()
    {


        $lists = admins::getLists();

        $this->getView()->assign('curAction', 'proxy_list');
        $this->getView()->assign('curMenu', 'proxys');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("proxy_list.html");
    }


    public function add_proxyAction()
    {
        
        $lists = admins::getRoleList(); 

        $this->getView()->assign('curAction', 'add_proxy');
        $this->getView()->assign('curMenu', 'proxys');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("add_proxy.html");
    }


    public function proxy_repostAction()
    {    
         $lists = admins::getLogs(); 

        $this->getView()->assign('curAction', 'adminLogs');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("proxy_repost.html");

    }
 
}
