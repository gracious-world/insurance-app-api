<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 报表管理
 */
class reportsController extends BaseControllers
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
     * 统计概况
     */
    public function indexAction()
    {

        
        $this->getView()->assign('curAction', 'monthly');
        $this->getView()->assign('curMenu', 'reports');
        $this->getView()->display("report_index.html");
    }

    public function monthlyAction()
    {
        $this->getView()->assign('curAction', 'monthly');
        $this->getView()->assign('curMenu', 'reports');
        $this->getView()->display("monthly.html");
    }

    public function daysAction()
    {
        $this->getView()->assign('curAction', 'days');
        $this->getView()->assign('curMenu', 'reports');
        $this->getView()->display("days.html");
    }
}
