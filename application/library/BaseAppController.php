<?php

/**
 * BaseAppController 交易所前端 API 基础控制器
 * 与 BaseApiController 的区别：响应格式使用 message 而不是 msg
 */
class BaseAppController extends BaseApiController
{
    /**
     * 重写响应方法，使用 message 字段而不是 msg
     */
    protected function respond(int $code, string $msg, $data): bool
    {
        echo json_encode(
            [
                'code' => $code,
                'message' => $msg,  // 交易所前端使用 message
                'data' => $data
            ],
            JSON_UNESCAPED_UNICODE
        );
        return false;
    }

    /**
     * 获取用户ID（前端用户，非管理员）
     * 与管理员token区分开，使用不同的缓存key前缀
     */
    protected function getUserIdFromToken()
    {
        $token = $this->getBearerToken();
        if (!$token) {
            return null;
        }
        
        // 使用用户token的缓存key
        $key = 'user_token:' . $token;
        
        if ($this->redis instanceof Redis) {
            $userId = $this->redis->get($key);
            return $userId ? (int) $userId : null;
        }
        
        $item = $this->session->__get($key);
        if (!$item || !isset($item['expire']) || $item['expire'] < time()) {
            $this->session->__unset($key);
            return null;
        }
        return (int) $item['value'];
    }

    /**
     * 生成用户token
     * 与管理员token区分开，使用不同的缓存key前缀
     */
    protected function generateUserToken($userId, $ttl = 86400 * 7)
    {
        $token = bin2hex(random_bytes(32));
        $key = 'user_token:' . $token;
        
        if ($this->redis instanceof Redis) {
            $this->redis->setex($key, $ttl, $userId);
        } else {
            $this->session->__set($key, ['value' => $userId, 'expire' => time() + $ttl]);
        }
        
        return $token;
    }

    /**
     * 要求用户登录（前端用户）
     * 如果未登录，返回错误并终止执行
     */
    protected function requireUserId()
    {
        $token = $this->getBearerToken();
        if (!$token) {
            $this->appError('未登录', 401);
            return false;
        }
        $userId = $this->getUserIdFromToken();
        if (!$userId) {
            $this->appError('登录已失效，请重新登录', 401);
            return false;
        }
        return (int) $userId;
    }

    /**
     * 成功响应（交易所前端格式，独立方法，不影响管理后台）
     * 返回格式: {"code": 200, "message": "success", "data": {...}}
     * 
     * @param mixed $data 返回的数据
     * @param string $message 成功消息，默认为 "success"
     * @return bool
     */
    protected function appSuccess($data = null, string $message = 'success'): bool
    {
        return $this->respond(200, $message, $data);
    }
 
    /**
     * 错误响应（交易所前端格式，独立方法，不影响管理后台）
     * 返回格式: {"code": xxx, "message": "错误信息", "data": null}
     * 
     * @param string $message 错误消息
     * @param int $code 错误码，默认为 400
     * @return bool
     */
    protected function appError(string $message, int $code = 400): bool
    {
        return $this->respond($code, $message, null);
    } 
}

