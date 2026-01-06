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
        Yaf_Dispatcher::getInstance()->disableView();
        $this->setCorsHeaders();
        
        // 处理 OPTIONS 预检请求
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit(0);
        }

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
        $GLOBALS['configs'] = configs::getConfigs(); 
    }

    protected function setCorsHeaders(): void
    {
        // 获取请求来源
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            $origin = $_SERVER['HTTP_ORIGIN'];
        } elseif (isset($_SERVER['HTTP_REFERER'])) {
            $refererUrl = parse_url($_SERVER['HTTP_REFERER']);
            $scheme = $refererUrl['scheme'] ?? 'http';
            $host = $refererUrl['host'] ?? '';
            $port = isset($refererUrl['port']) ? ':' . $refererUrl['port'] : '';
            $origin = $scheme . '://' . $host . $port;
        } else {
            $origin = '*';
        }
        
        // 允许的来源列表（可以根据需要配置）
        $allowedOrigins = [
            'http://localhost:3006',
            'http://localhost:3000',
            'http://127.0.0.1:3006',
            'http://127.0.0.1:3000',
            'http://c.com',
            // 可以添加其他允许的域名 
        ]; 
        
        // 如果请求来源在允许列表中，使用该来源；否则使用通配符（开发环境）
        if ($origin !== '*' && in_array($origin, $allowedOrigins)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        } else {
            // 开发环境使用通配符，生产环境建议明确指定允许的域名
            header('Access-Control-Allow-Origin: *');
        }
        
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, Accept, Origin');
        header('Access-Control-Max-Age: 86400'); // 预检请求缓存时间（24小时）
        
        // 确保头部已发送
        if (function_exists('header_remove')) {
            // 移除可能冲突的头部
            header_remove('X-Powered-By');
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



