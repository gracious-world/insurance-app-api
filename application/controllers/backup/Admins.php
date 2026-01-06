<?php

defined('IN_PRJ') or die('No permission resources.');

 
class adminsController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }
  

     public function adminListAction()
    {

        $roles = admins::getRoleList();
        
        $sessions = admins::getSessions();
        $this->getView()->assign('sessions', $sessions);


        $this->getView()->assign('roles', $roles);


        $lists = admins::getLists();

        $this->getView()->assign('curAction', 'adminList');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("adminList.html");
    }


    public function permissionsAction()
    {
        
        $lists = admins::getRoleList(); 

        $this->getView()->assign('curAction', 'permissions');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("admin_permissions.html");
    }


    public function adminlogsAction()
    {    
         $lists = admins::getLogs(); 

        $this->getView()->assign('curAction', 'adminLogs');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("adminlogs.html");

    }

    public function kickAction()
    {        
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        admins::delSessionAdmin($id,'1');
        die();

    }

    public function blockAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        $data['status'] ='1';
        admins::updateItem($id,$data);
        die(); 
    }
    public function openAction()
    {
        $opt = $this->request->getPost('opt');
        $id = $this->request->getPost('id');
        $data['status'] ='8';
        admins::updateItem($id,$data);
        die(); 
    }
 
}
