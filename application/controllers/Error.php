<?php

/**
 * ErrorController 错误处理控制器
 * 处理 404、500 等错误
 */
class ErrorController extends Yaf_Controller_Abstract
{
    /**
     * 处理错误
     * Yaf 会在发生错误时自动调用此方法
     */
    public function errorAction()
    {
        $exception = $this->getRequest()->getException();
        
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
        
        $code = 404;
        $message = '接口不存在';
        
        if ($exception) {
            $code = $exception->getCode();
            $message = $exception->getMessage();
            
            // 如果是路由错误，返回 404
            if ($exception instanceof Yaf_Exception_RouterFailed || 
                $exception instanceof Yaf_Exception_LoadFailed) {
                $code = 404;
                $message = '接口不存在或路径错误';
            }
        }
        
        // 根据错误类型设置 HTTP 状态码
        if ($code == 404) {
            http_response_code(404);
        } else {
            http_response_code(500);
        }
        
        // 返回 JSON 格式错误信息
        echo json_encode([
            'code' => $code,
            'msg' => $message,
            'data' => null
        ], JSON_UNESCAPED_UNICODE);
        
        return false;
    }
    
    /**
     * 处理 404 错误（未找到的接口）
     */
    public function notFoundAction()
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

