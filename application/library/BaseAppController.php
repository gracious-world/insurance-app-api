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
        $tmp = base64_decode($token);
        $tmp = json_decode($tmp,true);
        $userId = $tmp['user_id'];
        // 使用用户token的缓存key
        $key = 'user_token:' . $userId;
        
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
        $flag = false;
        $token = $this->getBearerToken();

        if ($token) {
            //判断redis 是否存在 以防伪造
            $tmp = base64_decode($token);
            $tmp = json_decode($tmp,true);
            $key = 'user_token:' . $tmp['user_id'];

            // 检查 Redis 实例是否存在
            if (!$this->redis || !($this->redis instanceof Redis)) {
                $this->appError('系统错误：Redis 未配置', 500);
                die();
            }

            if(!$this->redis->get($key)){
                $flag = false;
                $this->appError('登录已失效，请重新登录', 401);
                die();
            } else {
                $flag = true;
                $userId = (int) $tmp['user_id'];
                
                // 激活在线状态：设置或更新 Redis 的 online:用户ID，过期时间5分钟（300秒）
                if ($userId > 0) {
                    $onlineKey = 'online:' . $userId;
                    $this->redis->setex($onlineKey, 300, '1');
                }
                
                return $userId;
            }
        }  else {
            $this->appError('未登录', 401);
            die();
        }
 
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

