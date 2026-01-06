<?php

class OrderController extends BaseApiController
{
    /**
     * GET /api/orders/spot
     * 获取现货订单列表
     */
    public function spotAction() 
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取分页参数
        $current = (int) $this->getRequest()->getQuery('current', 1);
        $size = (int) $this->getRequest()->getQuery('size', 20);
        $start = ($current - 1) * $size;

        // 获取筛选参数
        $userId = trim($this->getRequest()->getQuery('userId', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $orderNo = trim($this->getRequest()->getQuery('orderNo', ''));
        $symbol = trim($this->getRequest()->getQuery('symbol', ''));
        $type = trim($this->getRequest()->getQuery('type', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $hangStatus = trim($this->getRequest()->getQuery('hangStatus', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT b.*, u.account, u.username 
                FROM inside_trade_buy b 
                LEFT JOIN users u ON b.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND b.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 订单号筛选
        if ($orderNo) {
            $orderNoEscaped = $GLOBALS['db']->escape_string($orderNo);
            $sql .= " AND b.order_no LIKE '%" . $orderNoEscaped . "%' ";
        }

        // 币对筛选
        if ($symbol) {
            $symbolEscaped = $GLOBALS['db']->escape_string($symbol);
            $sql .= " AND b.symbol LIKE '%" . $symbolEscaped . "%' ";
        }

        // 委托方式筛选
        if ($type !== '') {
            $type = intval($type);
            $sql .= " AND b.type = " . $type . " ";
        }

        // 交易进度筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND b.status = " . $status . " ";
        }

        // 挂单状态筛选
        if ($hangStatus !== '') {
            $hangStatus = intval($hangStatus);
            $sql .= " AND b.hang_status = " . $hangStatus . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND b.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND b.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT b.*, u.account, u.username', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY b.id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $username = $row['username'] ?? $row['account'] ?? '';
            
            // 格式化撤单时间
            $cancelTime = null;
            if (isset($row['cancel_time']) && $row['cancel_time']) {
                $cancelTime = date('Y-m-d H:i:s', $row['cancel_time']);
            }

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'orderNo' => $row['order_no'] ?? '',
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'entrustType' => (int) ($row['entrust_type'] ?? 1),
                'symbol' => $row['symbol'] ?? '',
                'type' => (int) ($row['type'] ?? 1),
                'entrustPrice' => (string) ($row['entrust_price'] ?? '0.00000000'),
                'triggerPrice' => $row['trigger_price'] ? (string) $row['trigger_price'] : null,
                'quoteCoinId' => (int) ($row['quote_coin_id'] ?? 0),
                'baseCoinId' => (int) ($row['base_coin_id'] ?? 0),
                'amount' => (string) ($row['amount'] ?? '0.00000000'),
                'tradedAmount' => (string) ($row['traded_amount'] ?? '0.00000000'),
                'money' => (string) ($row['money'] ?? '0.00000000'),
                'tradedMoney' => (string) ($row['traded_money'] ?? '0.00000000'),
                'status' => (int) ($row['status'] ?? 1),
                'cancelTime' => $cancelTime,
                'hangStatus' => (int) ($row['hang_status'] ?? 1),
                'createTime' => $row['created_at'] ?? '',
                'updateTime' => $row['updated_at'] ?? ''
            ];
        }

        return $this->success([
            'records' => $records,
            'total' => $total,
            'current' => $current,
            'size' => $size
        ]);
    }

    /**
     * GET /api/orders/contract
     * 获取合约订单列表
     */
    public function contractAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取分页参数
        $current = (int) $this->getRequest()->getQuery('current', 1);
        $size = (int) $this->getRequest()->getQuery('size', 20);
        $start = ($current - 1) * $size;

        // 获取筛选参数
        $userId = trim($this->getRequest()->getQuery('userId', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $orderNo = trim($this->getRequest()->getQuery('orderNo', ''));
        $symbol = trim($this->getRequest()->getQuery('symbol', ''));
        $direction = trim($this->getRequest()->getQuery('direction', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 contract_order 或 inside_trade_contract
        // 如果表名不同，请修改这里的表名
        $tableName = 'contract_order'; // 可以根据实际情况修改为 inside_trade_contract 或其他表名
        $sql = "SELECT c.*, u.account, u.username, u.agent_id, u.parents_id 
                FROM {$tableName} c 
                LEFT JOIN users u ON c.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND c.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 订单号筛选
        if ($orderNo) {
            $orderNoEscaped = $GLOBALS['db']->escape_string($orderNo);
            $sql .= " AND c.order_no LIKE '%" . $orderNoEscaped . "%' ";
        }

        // 币对筛选
        if ($symbol) {
            $symbolEscaped = $GLOBALS['db']->escape_string($symbol);
            $sql .= " AND c.symbol LIKE '%" . $symbolEscaped . "%' ";
        }

        // 方向筛选
        if ($direction !== '') {
            $direction = intval($direction);
            $sql .= " AND c.direction = " . $direction . " ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND c.status = " . $status . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND c.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND c.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT c.*, u.account, u.username, u.agent_id, u.parents_id", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY c.id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 批量获取用户信息（包括代理信息）
        $userIds = [];
        foreach ($list as $row) {
            if (isset($row['user_id']) && $row['user_id']) {
                $userIds[] = intval($row['user_id']);
            }
        }
        $userMap = [];
        if (!empty($userIds)) {
            $userIdsStr = implode(',', array_unique($userIds));
            $userSql = "SELECT user_id, account, username, agent_id, parents_id FROM users WHERE user_id IN (" . $userIdsStr . ")";
            $userList = $GLOBALS['db']->getAll($userSql);
            if (is_array($userList)) {
                foreach ($userList as $userRow) {
                    $userMap[$userRow['user_id']] = $userRow;
                }
            }
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $userInfo = $userMap[$row['user_id']] ?? null;
            $username = $userInfo['account'] ?? $userInfo['username'] ?? '';
            
            // 获取代理信息
            $totalAgent = '-';
            $superior = '-';
            if ($userInfo) {
                // 获取总代信息
                if (isset($userInfo['agent_id']) && $userInfo['agent_id']) {
                    $agentSql = "SELECT account, username FROM users WHERE user_id = " . intval($userInfo['agent_id']);
                    $agentRow = $GLOBALS['db']->getRow($agentSql);
                    if ($agentRow) {
                        $totalAgent = $agentRow['account'] ?? $agentRow['username'] ?? '-';
                    }
                }
                // 获取上级信息
                if (isset($userInfo['parents_id']) && $userInfo['parents_id']) {
                    $parentSql = "SELECT account, username FROM users WHERE user_id = " . intval($userInfo['parents_id']);
                    $parentRow = $GLOBALS['db']->getRow($parentSql);
                    if ($parentRow) {
                        $superior = $parentRow['account'] ?? $parentRow['username'] ?? '-';
                    }
                }
            }

            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'totalAgent' => $totalAgent,
                'superior' => $superior,
                'orderNo' => $row['order_no'] ?? $row['orderNo'] ?? '',
                'symbol' => $row['symbol'] ?? '',
                'direction' => (int) ($row['direction'] ?? 1),
                'status' => (int) ($row['status'] ?? 0),
                'leverage' => (string) ($row['leverage'] ?? $row['leverage_multiple'] ?? '1'),
                'margin' => (string) ($row['margin'] ?? $row['margin_amount'] ?? '0.00000000'),
                'quantity' => (string) ($row['quantity'] ?? $row['amount'] ?? $row['volume'] ?? '0.00000000'),
                'openPrice' => (string) ($row['open_price'] ?? $row['openPrice'] ?? '0.00000000'),
                'closePrice' => $row['close_price'] ? (string) $row['close_price'] : ($row['closePrice'] ?? null),
                'closeProfit' => $row['close_profit'] ? (string) $row['close_profit'] : ($row['closeProfit'] ?? null),
                'liquidationPrice' => $row['liquidation_price'] ? (string) $row['liquidation_price'] : ($row['liquidationPrice'] ?? null),
                'openTime' => $row['open_time'] ?? $row['openTime'] ?? null,
                'closeTime' => $row['close_time'] ?? $row['closeTime'] ?? null,
                'fee' => (string) ($row['fee'] ?? $row['fee_amount'] ?? '0.00000000'),
                'takeProfitPrice' => $row['take_profit_price'] ? (string) $row['take_profit_price'] : ($row['takeProfitPrice'] ?? null),
                'stopLossPrice' => $row['stop_loss_price'] ? (string) $row['stop_loss_price'] : ($row['stopLossPrice'] ?? null),
                'entrustPrice' => $row['entrust_price'] ? (string) $row['entrust_price'] : ($row['entrustPrice'] ?? null),
                'entrustTime' => $row['entrust_time'] ?? $row['entrustTime'] ?? null,
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? '',
                'updateTime' => $row['updated_at'] ?? $row['update_time'] ?? ''
            ];
        }

        return $this->success([
            'records' => $records,
            'total' => $total,
            'current' => $current,
            'size' => $size
        ]);
    }

    /**
     * GET /api/orders/second-contract
     * 获取秒合约订单列表
     */
    public function secondContractAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取分页参数
        $current = (int) $this->getRequest()->getQuery('current', 1);
        $size = (int) $this->getRequest()->getQuery('size', 20);
        $start = ($current - 1) * $size;

        // 获取筛选参数
        $userId = trim($this->getRequest()->getQuery('userId', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $symbolId = trim($this->getRequest()->getQuery('symbolId', ''));
        $direction = trim($this->getRequest()->getQuery('direction', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $result = trim($this->getRequest()->getQuery('result', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 second_contract_order 或 micro_contract_order
        // 如果表名不同，请修改这里的表名
        $tableName = 'second_contract_order'; // 可以根据实际情况修改为 micro_contract_order 或其他表名
        $sql = "SELECT s.*, u.account, u.username 
                FROM {$tableName} s 
                LEFT JOIN users u ON s.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND s.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 交易对ID筛选
        if ($symbolId) {
            if (is_numeric($symbolId)) {
                $sql .= " AND s.symbol_id = " . intval($symbolId) . " ";
            }
        }

        // 方向筛选
        if ($direction !== '') {
            $direction = intval($direction);
            $sql .= " AND s.direction = " . $direction . " ";
        }

        // 平仓状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND s.status = " . $status . " ";
        }

        // 结果筛选
        if ($result !== '') {
            $result = intval($result);
            $sql .= " AND s.result = " . $result . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND s.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND s.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT s.*, u.account, u.username", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY s.id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $username = $row['username'] ?? $row['account'] ?? '';
            
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'symbolId' => (int) ($row['symbol_id'] ?? $row['coin_id'] ?? 0),
                'symbol' => $row['symbol'] ?? $row['coin_name'] ?? null,
                'amount' => (string) ($row['amount'] ?? $row['money'] ?? '0.00000000'),
                'seconds' => (int) ($row['seconds'] ?? $row['second'] ?? 0),
                'direction' => (int) ($row['direction'] ?? 1),
                'openPrice' => (string) ($row['open_price'] ?? $row['openPrice'] ?? $row['price'] ?? '0.00000000'),
                'closePrice' => $row['close_price'] ? (string) $row['close_price'] : ($row['closePrice'] ?? null),
                'status' => (int) ($row['status'] ?? $row['close_status'] ?? 0),
                'result' => (int) ($row['result'] ?? $row['profit_result'] ?? 0),
                'control' => $row['control'] ?? $row['adjust'] ?? null,
                'fee' => (string) ($row['fee'] ?? $row['fee_amount'] ?? '0.00000000'),
                'profit' => $row['profit'] ? (string) $row['profit'] : ($row['profit_amount'] ?? null),
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? '',
                'updateTime' => $row['updated_at'] ?? $row['update_time'] ?? $row['close_time'] ?? ''
            ];
        }

        return $this->success([
            'records' => $records,
            'total' => $total,
            'current' => $current,
            'size' => $size
        ]);
    }

    /**
     * GET /api/orders/finance-order
     * 获取理财订单列表
     */
    public function financeOrderAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取分页参数
        $current = (int) $this->getRequest()->getQuery('current', 1);
        $size = (int) $this->getRequest()->getQuery('size', 20);
        $start = ($current - 1) * $size;

        // 获取筛选参数
        $userId = trim($this->getRequest()->getQuery('userId', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $periodId = trim($this->getRequest()->getQuery('periodId', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 finance_order 或 pledge_finance_order
        // 如果表名不同，请修改这里的表名
        $tableName = 'finance_order'; // 可以根据实际情况修改为 pledge_finance_order 或其他表名
        $sql = "SELECT f.*, u.account, u.username 
                FROM {$tableName} f 
                LEFT JOIN users u ON f.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND f.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 周期ID筛选
        if ($periodId) {
            if (is_numeric($periodId)) {
                $sql .= " AND f.period_id = " . intval($periodId) . " ";
            }
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND f.status = " . $status . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND f.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND f.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT f.*, u.account, u.username", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY f.id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $username = $row['username'] ?? $row['account'] ?? '';
            
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'periodId' => (int) ($row['period_id'] ?? $row['periodId'] ?? 0),
                'period' => $row['period'] ?? $row['period_days'] ?? $row['days'] ?? '',
                'amount' => (string) ($row['amount'] ?? $row['money'] ?? '0.00000000'),
                'yieldRate' => (string) ($row['yield_rate'] ?? $row['yieldRate'] ?? $row['rate'] ?? '0.00'),
                'totalProfit' => (string) ($row['total_profit'] ?? $row['totalProfit'] ?? $row['profit'] ?? '0.00000000'),
                'status' => (int) ($row['status'] ?? 1),
                'interestDate' => $row['interest_date'] ?? $row['interestDate'] ?? $row['start_date'] ?? null,
                'endDate' => $row['end_date'] ?? $row['endDate'] ?? null,
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? '',
                'updateTime' => $row['updated_at'] ?? $row['update_time'] ?? ''
            ];
        }

        return $this->success([
            'records' => $records,
            'total' => $total,
            'current' => $current,
            'size' => $size
        ]);
    }

    /**
     * GET /api/orders/loan-list
     * 获取借贷列表
     */
    public function loanListAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取分页参数
        $current = (int) $this->getRequest()->getQuery('current', 1);
        $size = (int) $this->getRequest()->getQuery('size', 20);
        $start = ($current - 1) * $size;

        // 获取筛选参数
        $userId = trim($this->getRequest()->getQuery('userId', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $name = trim($this->getRequest()->getQuery('name', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 loan 或 loan_record
        // 如果表名不同，请修改这里的表名
        $tableName = 'loan'; // 可以根据实际情况修改为 loan_record 或其他表名
        $sql = "SELECT l.*, u.account, u.username 
                FROM {$tableName} l 
                LEFT JOIN users u ON l.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND l.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 名称筛选
        if ($name) {
            $nameEscaped = $GLOBALS['db']->escape_string($name);
            $sql .= " AND (l.name LIKE '%" . $nameEscaped . "%' OR l.title LIKE '%" . $nameEscaped . "%' OR l.loan_name LIKE '%" . $nameEscaped . "%') ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND l.status = " . $status . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND l.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND l.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT l.*, u.account, u.username", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY l.id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $username = $row['username'] ?? $row['account'] ?? '';
            
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'name' => $row['name'] ?? $row['title'] ?? $row['loan_name'] ?? '',
                'amount' => (string) ($row['amount'] ?? $row['money'] ?? $row['loan_amount'] ?? '0.00000000'),
                'interestRate' => (string) ($row['interest_rate'] ?? $row['interestRate'] ?? $row['rate'] ?? '0.00'),
                'status' => (int) ($row['status'] ?? 0),
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? '',
                'updateTime' => $row['updated_at'] ?? $row['update_time'] ?? ''
            ];
        }

        return $this->success([
            'records' => $records,
            'total' => $total,
            'current' => $current,
            'size' => $size
        ]);
    }
}

