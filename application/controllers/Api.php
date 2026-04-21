<?php

/**
 * ApiController 兜底控制器
 * 当访问 /api/xxx 但路由未匹配时，Yaf 会尝试加载此控制器
 * 此控制器返回 404 错误
 */
class Api_IndexController extends Yaf_Controller_Abstract
{
    /**
     * 默认 action，返回 404
     */
    public function indexAction()
    {
        // 禁用视图渲染
        Yaf_Dispatcher::getInstance()->disableView();
        
        // 设置响应头
        header('Content-Type: application/json; charset=utf-8');
        
        // 设置 CORS 头
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
        } else {
            header('Access-Control-Allow-Origin: *');
        }
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, Accept, Origin');
        
        // 处理 OPTIONS 预检请求
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit(0);
        }
        
        http_response_code(404);
        
        // 返回 JSON 格式错误信息
        echo json_encode([
            'code' => 404,
            'msg' => '接口不存在',
            'data' => null
        ], JSON_UNESCAPED_UNICODE);
        
        return false;
    }
}

