<?php

defined('IN_PRJ') or die('No permission resources.');

/**
 * 平台管理
 */
class platformController extends BaseControllers
{

    public function init()
    {
        parent::init();
        if (!parent::isLogined()) {
            header("location:/index.php?c=login");
            die();
        }
    }

    // 平台设置
    public function settingAction()
    {

        $setting  = configs::getConfigs();

        $this->getView()->assign('data', $setting);
        unset($setting['google_code'], $setting['chain_option'], $setting['android_direct'], $setting['ios_direct']);
        $settings = $setting;
        $this->getView()->assign('settings', $settings);
        $this->getView()->assign('curAction', 'setting');
        $this->getView()->display("setting.html");
    }

    //更新setting 缓存  
    public function post_settingAction()
    {

        $data = configs::getConfigs();
        print_r($data);
    }
    /**
     * 定时反馈平台通知 
     * 返回JSON 
     */
    public function getNotifyAction()
    {
        $data = array();
        // 
        $data['rechange'] = recharge::getNewRechargeToNotify();
        $data['withdraw'] = withdraw::getNewWithDrawToNotify();
        $data['feedback'] = feedback::getNewFeedbackToNotify();

        die(json_encode($data));
    }

    // 文章列表 
    public function articleAction()
    {

        $lists = articles::getLists();

        $this->getView()->assign('curAction', 'article');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("articles.html");
    }

    // 抓取的文章列表 
    public function grabAction()
    {

        $lists = articles::getLists();

        $this->getView()->assign('curAction', 'grab');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('lists', $lists);

        $this->getView()->display("grab_articles.html");
    }
    //用户反馈
    public function feedbackAction()
    {
        $username =   $this->request->get('username');

        $lists = articles::feedbacks($username);

        $this->getView()->assign('curAction', 'feedback');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->assign('feedbacks', $lists);

        $this->getView()->display("feedbacks.html");
    }

    //编辑文章， 用原来的编辑器
    public function edit_articleAction()
    {
        $act =   $this->request->getPost('act');
        if ($act == 'post') {
            $id =   $this->request->getPost('id');
            $data['title'] =   $this->request->getPost('title');

            $data['lang'] =   $this->request->getPost('lang');
            $data['author'] =   $this->request->getPost('author');
            $data['sorts'] =   $this->request->getPost('sorts');
            $data['views'] =   $this->request->getPost('views');
            $data['content'] =   $this->request->getPost('content');
            $data['create_time'] =  $this->request->getPost('create_time');
            if ($data['create_time']) {
                $data['create_time'] = strtotime($data['create_time']);
            }
            if ($_POST['recommend'] == '1') {
                $data['recommend'] = '1';
            } else {
                $data['recommend'] = '0';
            }
            if ($_POST['audit'] == '1') {
                $data['audit'] = '1';
            } else {
                $data['audit'] = '0';
            }
            if ($_POST['display'] == '1') {
                $data['display'] = '1';
            } else {
                $data['display'] = '0';
            }
            //差上传封面图和缩略图
            if (articles::updateItem($id, $data)) {
                echo "<script>alert('编辑完成'); setTimeout(\"location.href='index.php?c=platform&a=article'\",1500);</script>";
            }

            die();
        }

        $id =   $this->request->get('id');
        $article = articles::getItem($id);

        //取得文章分类
        $article_cate = articles::getCates();
        $this->getView()->assign('article_cate', $article_cate);

        $this->getView()->assign('article', $article);
        $this->getView()->assign('curAction', 'article');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->display("edit_article.html");
    }

    public function add_articleAction()
    {
        $act =   $this->request->getPost('act');
        if ($act == 'post') {

            $data['title'] =   $this->request->getPost('title');

            $data['lang'] =   $this->request->getPost('lang');
            $data['author'] =   $this->request->getPost('author');
            $data['sorts'] =   $this->request->getPost('sorts');
            $data['views'] =   $this->request->getPost('views');
            $data['content'] =   $this->request->getPost('content');
            $data['create_time'] =  $this->request->getPost('create_time');
            if ($data['create_time']) {
                $data['create_time'] = strtotime($data['create_time']);
            }
            if ($_POST['recommend'] == '1') {
                $data['recommend'] = '1';
            } else {
                $data['recommend'] = '0';
            }
            if ($_POST['audit'] == '1') {
                $data['audit'] = '1';
            } else {
                $data['audit'] = '0';
            }
            if ($_POST['display'] == '1') {
                $data['display'] = '1';
            } else {
                $data['display'] = '0';
            }
            //差上传封面图和缩略图
            if (articles::updateItem($id, $data)) {
                echo "<script>alert('新加完成'); setTimeout(\"location.href='index.php?c=platform&a=article'\",1500);</script>";
            }

            die();
        }

        //支持的语言版本
        $lang = $GLOBALS['lang'];
 
        //取得文章分类
        $article_cate = articles::getCates();
        $this->getView()->assign('article_cate', $article_cate);

        $this->getView()->assign('langs', $lang);
        $this->getView()->assign('curAction', 'article');
        $this->getView()->assign('curMenu', 'platform');
        $this->getView()->display("add_article.html");
    }
}
