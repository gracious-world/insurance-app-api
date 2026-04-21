<?php

defined('IN_PRJ') or die('No permission resources.');

// 显式导入 user 模型（使用 require_once 确保文件被加载）
if (!class_exists('user', false)) {
    require_once APP_PATH . '/application/models/user.php';
}

/**
 * 主页的一些方法
 * 访问这些方法必须要登录
 * 根据token 判断
 */
class Api_HomeController extends BaseAppController
{
    protected $userId = null;

    public function init()
    {
        parent::init();  
        // BaseAppController 已经处理了 JSON 响应和 CORS
        
        // 验证用户登录，所有方法都需要登录
        $userId = $this->requireUserId();
        if ($userId === false) {
            // requireUserId() 已经输出了错误响应并返回 false
            // 这里直接返回，阻止后续代码执行
            return false;
        }
        $this->userId = $userId;
 
    }

    /**
     * GET /api/home/index
     * 首页数据
     */
    public function indexAction()
    {
        // 这里可以获取首页数据
        // $userId 已经通过 init() 验证并赋值给 $this->userId
         
        $data = [
            'user_id' => $this->userId,
            'message' => '欢迎访问首页'
        ];
        
        return $this->appSuccess($data);
    }

    /**
     * GET /api/home/userInfo
     * 获取用户信息
     */
    public function userInfoAction()
    {
        // 根据 $this->userId 获取用户信息
        $sql = "SELECT id, username, balance, edc_point, vip_level FROM caipiao_member WHERE id = " . (int)$this->userId;
        $userInfo = $GLOBALS['db']->getRow($sql);
        
        if (!$userInfo) {
            return $this->appError('用户不存在', 404);
        }
        
        return $this->appSuccess($userInfo);
    }

    /**
     * GET /api/home/products
     * 获取产品列表
     */
    public function productsAction()
    {
        // 获取产品列表
        $sql = "SELECT * FROM products WHERE status = 1 ORDER BY id ASC";
        $products = $GLOBALS['db']->getAll($sql);
        
        if (!is_array($products)) {
            $products = [];
        }
        
        return $this->appSuccess($products);
    }

    /**
     * GET /api/home/productDetail
     * 按传入的ID 获取产品详情
     */
    public function productDetailAction()
    {
        // 支持从查询参数或JSON body获取id
        $id = $this->getRequest()->getQuery('id');
        if (!$id) {
            $id = $this->getRequest()->getParam('id');
        }
        if (!$id) {
            $id = $this->getJsonParam('id');
        }
        
        if(!$id){
            return $this->appError('ID不能为空', 400);
        }
        
        $sql = "SELECT * FROM products WHERE id = " . (int)$id . " LIMIT 1";
        $product = $GLOBALS['db']->getRow($sql);
        
        if (!$product) {
            return $this->appError('产品不存在', 404);
        }
        
        return $this->appSuccess($product);
    }
    /**
     * Summary of helpDetailAction
     * @param mixed $id
     * @return void
     */
    public function helpDetailAction($id)
    {
        $id = $this->getRequest()->getQuery('id');
        $sql = "SELECT * FROM caipiao_activity WHERE id = " . (int)$id . " LIMIT 1";
        $helpDetail = $GLOBALS['db']->getRow($sql);
        return $this->appSuccess($helpDetail);
    }
}