<?php

class SystemController extends BaseApiController
{  
    private array $routeMap = [
        '用户管理' => ['name' => 'UserManage', 'path' => '/system', 'component' => '/index/index', 'roles' => ['R_SUPER', 'R_ADMIN']],
        '用户列表' => ['name' => 'UserList', 'path' => 'user', 'component' => '/system/user'],
        '实名认证' => ['name' => 'UserReal', 'path' => 'user-real', 'component' => '/system/user-real'],
        '站内信息' => ['name' => 'UserMessage', 'path' => 'user-message', 'component' => '/system/user_message'],
        '用户钱包地址' => ['name' => 'UserWallet', 'path' => 'user-wallet', 'component' => '/system/user_wallet'],
        '用户提款信息' => ['name' => 'UserWithdraw', 'path' => 'user-withdraw', 'component' => '/dashboard/console'],
        '用户日志' => ['name' => 'UserLogs', 'path' => 'user-logs', 'component' => '/system/user-logs'],
        '币种管理' => ['name' => 'CurrencyManage', 'path' => '/currency', 'component' => '/index/index'],
        '币种市场列表' => ['name' => 'CurrencyMarket', 'path' => 'market', 'component' => '/currency/market'],
        '市场分类' => ['name' => 'MarketCategory', 'path' => 'market-category', 'component' => '/currency/market-category'],
        '永续合约配置' => ['name' => 'ContractConfig', 'path' => 'contract-config', 'component' => '/currency/contract-config'],
        '期权秒合约配置' => ['name' => 'OptionConfig', 'path' => 'option-config', 'component' => '/currency/option-config'],
        '币币配置' => ['name' => 'SpotConfig', 'path' => 'spot-config', 'component' => '/dashboard/console'],
        '资金管理' => ['name' => 'FinanceManage', 'path' => '/finance', 'component' => '/index/index'],
        '充值列表' => ['name' => 'RechargeList', 'path' => 'recharge', 'component' => '/finance/recharge'],
        '提现列表' => ['name' => 'WithdrawList', 'path' => 'withdraw', 'component' => '/finance/withdraw'],
        '账变列表' => ['name' => 'AccountChange', 'path' => 'account-change', 'component' => '/finance/account-change'],
        '返佣列表' => ['name' => 'CommissionList', 'path' => 'commission', 'component' => '/finance/commission'],
        '行情控制' => ['name' => 'MarketControl', 'path' => '/market', 'component' => '/index/index'],
        '币种调控' => ['name' => 'CoinControl', 'path' => 'coin-control', 'component' => '/market/coin-control'],
        'K线历史' => ['name' => 'KlineHistory', 'path' => 'kline-history', 'component' => '/market/kline-history'],
        '订单管理' => ['name' => 'OrderManage', 'path' => '/orders', 'component' => '/index/index'],
        '币币交易订单' => ['name' => 'SpotOrders', 'path' => 'spot', 'component' => '/orders/spot'],
        '永续合约订单' => ['name' => 'ContractOrders', 'path' => 'contract', 'component' => '/orders/contract'],
        '秒合约' => ['name' => 'SecondContract', 'path' => 'second-contract', 'component' => '/orders/second-contract'],
        '期权订单' => ['name' => 'OptionOrder', 'path' => 'option-order', 'component' => '/dashboard/console'],
        '理财订单' => ['name' => 'FinanceOrder', 'path' => 'finance-order', 'component' => '/orders/finance-order'],
        '借贷列表' => ['name' => 'LoanList', 'path' => 'loan-list', 'component' => '/orders/loan-list'],
        '运营配置' => ['name' => 'OperationConfig', 'path' => '/operation', 'component' => '/index/index'],
        '充值配置' => ['name' => 'RechargeConfig', 'path' => 'recharge-config', 'component' => '/operation/recharge-config'],
        '提款配置' => ['name' => 'WithdrawConfig', 'path' => 'withdraw-config', 'component' => '/operation/withdraw-config'],
        '质押理财配置' => ['name' => 'PledgeFinanceConfig', 'path' => 'pledge-finance-config', 'component' => '/operation/pledge-finance-config'],
        '借款配置' => ['name' => 'LoanConfig', 'path' => 'loan-config', 'component' => '/operation/loan-config'],
        '文章公告' => ['name' => 'ArticleNotify', 'path' => '/articles', 'component' => '/index/index'],
        '新闻列表' => ['name' => 'NewsList', 'path' => 'news-list', 'component' => '/articles/news-list'],
        '帮助中心' => ['name' => 'HelpCenter', 'path' => 'help-center', 'component' => '/articles/help-center'],
        '公告列表' => ['name' => 'NoticeList', 'path' => 'notice-list', 'component' => '/articles/notice-list'],
        '单页管理' => ['name' => 'SinglePage', 'path' => 'single-page', 'component' => '/articles/single-page'],
        '系统管理' => ['name' => 'SystemSetting', 'path' => '/admin', 'component' => '/index/index'],
        '全局配置' => ['name' => 'GlobalConfig', 'path' => 'global-config', 'component' => '/admin/global-config'],
        '语言列表' => ['name' => 'LanguageList', 'path' => 'language-list', 'component' => '/admin/language-list'],
        '域名配置' => ['name' => 'DomainConfig', 'path' => 'domain-config', 'component' => '/admin/domain-config'],
        '语言配置' => ['name' => 'LanguageConfig', 'path' => 'language-config', 'component' => '/admin/language-config'],
        '管理员列表' => ['name' => 'AdminList', 'path' => 'admin-list', 'component' => '/admin-system/admin-list'],
        'IP黑名单' => ['name' => 'IpBlacklist', 'path' => 'ip-blacklist', 'component' => '/admin-system/ip-blacklist'],
        '后台操作记录' => ['name' => 'AdminLog', 'path' => 'admin-log', 'component' => '/admin-system/admin-log'],
        '发送记录' => ['name' => 'SendLog', 'path' => 'send-log', 'component' => '/admin-system/send-log'],
        'Dashboard' => ['name' => 'Dashboard', 'path' => '/dashboard', 'component' => '/index/index', 'roles' => ['R_SUPER', 'R_ADMIN']],
        '仪表盘概览' => ['name' => 'DashboardConsole', 'path' => 'console', 'component' => '/dashboard/console']
    ];  
     
    /** 
     * GET /api/system/menus/simple
     */
    public function menusSimpleAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $rows = AdminMenu::getVisibleMenus();
        $tree = $this->buildMenuTree($rows);
        $menus = $this->transformMenus($tree);
        return $this->success($menus);
    }

    private function buildMenuTree(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $menu) {
            $menu['children'] = [];
            $indexed[$menu['id']] = $menu;
        }

        $tree = [];
        foreach ($indexed as $id => &$menu) {
            $parentId = (int) $menu['parent_id'];
            if ($parentId > 0 && isset($indexed[$parentId])) {
                $indexed[$parentId]['children'][] = &$menu;
            } else {
                $tree[] = &$menu;
            }
        }
        unset($menu);

        return $tree;
    }

    private function transformMenus(array $tree, bool $isRoot = true): array
    {
        $routes = [];
        foreach ($tree as $menu) {
            $route = $this->convertMenuToRoute($menu, $isRoot);
            if ($route) {
                $routes[] = $route;
            }
        }
        return $routes;
    }

    private function convertMenuToRoute(array $menu, bool $isRoot): ?array
    {
        $children = $this->transformMenus($menu['children'], false);
        $routeConfig = $this->routeMap[$menu['title']] ?? null;

        $path = $routeConfig['path'] ?? $menu['uri'] ?? null;
        // 优先使用 routeMap 中配置的 component
        $component = null;
        if ($routeConfig && isset($routeConfig['component']) && $routeConfig['component']) {
            $component = $routeConfig['component'];
        } elseif (isset($menu['uri']) && $menu['uri'] && $menu['uri'] !== '/') {
            $component = $menu['uri'];
        }

        if ($isRoot) {
            if (!$path) {
                $path = '/menu-' . $menu['id'];
            }
            if (!$component || $component === $path) {
                $component = '/index/index';
            }
        } else {
            if (!$path) {
                return null;
            }
            // 对于子路由，如果 component 未设置，使用 path（但 routeMap 中应该已经配置了 component）
            if (!$component) {
                $component = $path;
            }
        }

        if ($path && $path[0] !== '/') {
            $path = ($isRoot ? '/' : '') . $path;
        }

        $routePath = $path ?? '';
        if (!$isRoot && $routePath) {
            $routePath = ltrim($routePath, '/');
            if (str_contains($routePath, '/')) {
                $segments = explode('/', $routePath);
                $routePath = end($segments);
            }
        }

        $route = [
            'id' => (int) $menu['id'],
            'name' => $routeConfig['name'] ?? ('Menu' . $menu['id']),
            'path' => $isRoot ? $path : $routePath,
            'component' => $component, // 直接使用 component，确保路径正确
            'meta' => [
                'title' => $routeConfig['metaTitle'] ?? $menu['title'],
                'icon' => $menu['icon'] ?? '',
                'roles' => $routeConfig['roles'] ?? ['R_SUPER', 'R_ADMIN'],
                'keepAlive' => $routeConfig['keepAlive'] ?? false
            ]
        ];

        if (!empty($children)) {
            $route['children'] = $children;
        }

        return $route;
    }
}



