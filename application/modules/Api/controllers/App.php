<?php

/**
 * 交易所前端 API 控制器
 * 处理 /api/app/ 下的所有接口
 * 指向 application/controllers/Admin/App.php 的逻辑
 * 使用 BaseAppController，响应格式为 {code, message, data}
 */
class AppController extends BaseAppController
{
    /**
     * 路由分发方法 - 处理动态路径
     * 例如: /api/app/user/login -> userLoginAction()
     *      /api/app/market/list -> marketListAction()
     */
    public function routeAction()
    {
        $request = $this->getRequest();
        $path = $request->getParam('path', '');
        
        if (empty($path)) {
            return $this->appError('路径不能为空', 404);
        } 
        
        // 将路径转换为方法名
        // 例如: user/login -> userLogin
        //      index/initConfig -> indexInitConfig
        $parts = explode('/', $path);
        $methodName = '';
        foreach ($parts as $part) {
            $methodName .= ucfirst($part);
        }
        $methodName = lcfirst($methodName) . 'Action';
        
        // 检查方法是否存在
        if (!method_exists($this, $methodName)) {
            return $this->appError('接口不存在: ' . $path, 404);
        }
        
        // 调用对应的方法
        return $this->$methodName();
    }
    
    /**
     * GET /api/app/index/initConfig
     * 获取初始化配置
     */
    public function initConfigAction()
    {
        $config = [
            'app_name' => '交易所',
            'version' => '1.0.0',
            'api_version' => '1.0',
            'timestamp' => time(),
        ];
        
        return $this->appSuccess($config);
    }

    /**
     * GET /api/app/user/info
     * 获取用户信息（前端用户，非管理员）
     */
    public function userInfoAction()
    {
        // 要求用户登录
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }

        // 获取用户信息
        $user = users::getItemById($userId);
        
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        return $this->appSuccess([
            'id' => $user['user_id'],
            'username' => $user['username'] ?? $user['account'] ?? '',
            'email' => $user['email'] ?? '',
            'phone' => $user['phone'] ?? '',
            // 其他用户信息...
        ]);
    }

    /**
     * POST /api/app/user/login
     * 用户登录（前端用户）
     */
    public function userLoginAction()
    {
        $username = trim((string) $this->getJsonParam('username', ''));
        $password = trim((string) $this->getJsonParam('password', ''));

        if ($username === '' || $password === '') {
            return $this->appError('用户名或密码不能为空');
        }

        // 调用用户登录逻辑
        $result = users::login($username, $password);
        
        // users::login 返回错误信息（字符串）或用户数据（数组）
        if (!is_array($result)) {
            return $this->appError($result);
        }

        // 生成用户token
        $token = $this->generateUserToken((int) $result['user_id']);
        
        return $this->appSuccess([
            'token' => $token,
            'refreshToken' => '',
            'userInfo' => [
                'id' => $result['user_id'],
                'username' => $result['username'] ?? '',
            ]
        ]);
    }

}

