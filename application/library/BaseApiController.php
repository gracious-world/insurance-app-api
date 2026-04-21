<?php

/**
 * BaseApiController 统一提供 JSON 输出与 Token 校验
 */
class BaseApiController extends Yaf_Controller_Abstract
{
    protected $jsonBody = [];
    protected $redis = null;
    protected $session = null;

    public function init()
    {
        // 先设置 CORS 头（必须在任何输出之前，包括 Yaf 的视图禁用）
        $this->setCorsHeaders();

        // 处理 OPTIONS 预检请求（必须在设置 CORS 头之后，在任何其他处理之前）
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            // 禁用视图输出
            Yaf_Dispatcher::getInstance()->disableView();
            // 设置响应状态码
            http_response_code(200);
            // 清空所有输出缓冲区，确保只返回头部
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            // 直接退出，只返回 CORS 头
            exit(0);
        }

        // 非 OPTIONS 请求才禁用视图
        Yaf_Dispatcher::getInstance()->disableView();

        header('Content-Type: application/json; charset=utf-8');

        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $this->jsonBody = $data;
            }
        }

        $this->redis = Yaf_Registry::get('_redis');
        $this->session = Yaf_Session::getInstance();

        $GLOBALS['db'] = Yaf_Registry::get('_db');
        $GLOBALS['mc'] = Yaf_Registry::get('_mc');
        $GLOBALS['redis'] = $this->redis;
        $GLOBALS['configs'] = Configs::getConfigs();
    }

    protected function setCorsHeaders(): void
    {
        // 允许所有来源访问
        header('Access-Control-Allow-Origin: *');

        // 允许所有类型的 HTTP 方法
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

        // 核心：允许客户端发送任何自定义请求头 (PHP 5.5+ 支持 '*')
        header('Access-Control-Allow-Headers: *');
        header('Access-Control-Expose-Headers: *');

        // 如果是 OPTIONS 预检请求，直接结束脚本
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
            exit;
        }
    }

    protected function success($data = null, string $msg = 'OK'): bool
    {
        return $this->respond(200, $msg, $data);
    }

    protected function error(string $msg = 'Error', int $code = 400, $data = null): bool
    {
        return $this->respond($code, $msg, $data);
    }

    protected function respond(int $code, string $msg, $data): bool
    {
        echo json_encode(
            [
                'code' => $code,
                'msg' => $msg,
                'data' => $data
            ],
            JSON_UNESCAPED_UNICODE
        );
        return false;
    }

    protected function getJsonParam(string $key, $default = null)
    {
        if (array_key_exists($key, $this->jsonBody)) {
            return $this->jsonBody[$key];
        }
        return $this->getRequest()->getPost($key, $default);
    }

    protected function getBearerToken(): ?string
    {
        $request = $this->getRequest();
        $header = $request->getServer('HTTP_AUTHORIZATION');
        if (!$header) {
            $header = $request->getServer('REDIRECT_HTTP_AUTHORIZATION');
        }
        if ($header) {
            if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
                return trim($matches[1]);
            }
            return trim($header);
        }

        $token = $request->getQuery('token');
        if (!$token) {
            $token = $request->getPost('token');
        }
        return $token ?: null;
    }

    protected function generateToken(int $adminId, int $ttl = 86400): string
    {
        $token = bin2hex(random_bytes(32));
        $this->cacheSet($this->getTokenCacheKey($token), $adminId, $ttl);
        return $token;
    }

    protected function removeToken(?string $token): void
    {
        if (!$token) {
            return;
        }
        $key = $this->getTokenCacheKey($token);
        if ($this->redis instanceof Redis) {
            $this->redis->del($key);
            return;
        }
        $this->session->__unset($key);
    }

    protected function getAdminIdFromToken(?string $token)
    {
        if (!$token) {
            return false;
        }
        return $this->cacheGet($this->getTokenCacheKey($token));
    }

    protected function requireAdminId()
    {
        $token = $this->getBearerToken();
        if (!$token) {
            $this->error('未登录', 401);
            return false;
        }
        $adminId = $this->getAdminIdFromToken($token);
        if (!$adminId) {
            $this->error('登录已失效，请重新登录', 401);
            return false;
        }
        return (int) $adminId;
    }

    private function cacheSet(string $key, $value, int $ttl): void
    {
        if ($this->redis instanceof Redis) {
            $this->redis->setex($key, $ttl, $value);
            return;
        }
        $this->session->__set($key, ['value' => $value, 'expire' => time() + $ttl]);
    }

    private function cacheGet(string $key)
    {
        if ($this->redis instanceof Redis) {
            return $this->redis->get($key);
        }
        $item = $this->session->__get($key);
        if (!$item || !isset($item['expire']) || $item['expire'] < time()) {
            $this->session->__unset($key);
            return false;
        }
        return $item['value'];
    }

    private function getTokenCacheKey(string $token): string
    {
        return 'admin_token:' . $token;
    }
}
