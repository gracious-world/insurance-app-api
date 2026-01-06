<?php

class FinanceController extends BaseApiController
{
    /**
     * GET /api/finance/recharge 
     * 获取充值列表
     */
    public function rechargeAction()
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
        $orderNumber = trim($this->getRequest()->getQuery('orderNumber', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $method = trim($this->getRequest()->getQuery('method', ''));
        $operator = trim($this->getRequest()->getQuery('operator', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT r.*, u.account, u.username, u.agent_id, u.parents_id 
                FROM recharge_record r 
                LEFT JOIN users u ON r.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND r.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%' OR r.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 订单号筛选
        if ($orderNumber) {
            $orderNumberEscaped = $GLOBALS['db']->escape_string($orderNumber);
            $sql .= " AND r.order_number LIKE '%" . $orderNumberEscaped . "%' ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND r.status = " . $status . " ";
        }

        // 方式筛选
        if ($method) {
            $methodEscaped = $GLOBALS['db']->escape_string($method);
            $sql .= " AND r.recharge_channel LIKE '%" . $methodEscaped . "%' ";
        }

        // 操作人筛选
        if ($operator) {
            $operatorEscaped = $GLOBALS['db']->escape_string($operator);
            $sql .= " AND r.operator LIKE '%" . $operatorEscaped . "%' ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND r.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND r.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT r.*, u.account, u.username, u.agent_id, u.parents_id', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY r.created_at DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 批量获取用户信息（包括代理信息和层级）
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
            $username = $userInfo['account'] ?? $userInfo['username'] ?? $row['username'] ?? '';
            
            // 获取代理信息
            $totalAgent = '-';
            $superior = '-';
            $level = '-';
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
                // 计算层级（简化处理，实际可能需要递归计算）
                // 这里假设层级存储在某个字段中，如果没有则默认为1
                $level = 1; // 可以根据实际业务逻辑计算
            }

            // 获取订单标题（如果有 title 字段，否则使用默认值）
            $title = $row['title'] ?? $row['remark'] ?? '系统充值';

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'orderNumber' => $row['order_number'] ?? $row['orderNumber'] ?? '',
                'title' => $title,
                'amount' => (string) ($row['amount'] ?? '0.00'),
                'rechargeInfo' => $row['recharge_info'] ?? $row['rechargeInfo'] ?? $row['remark'] ?? null,
                'status' => (int) ($row['status'] ?? 0),
                'method' => $row['recharge_channel'] ?? $row['method'] ?? '',
                'operator' => $row['operator'] ?? '',
                'reviewTime' => $row['review_time'] ?? $row['reviewTime'] ?? $row['updated_at'] ?? null,
                'createTime' => $row['created_at'] ?? '',
                'level' => $level,
                'totalAgent' => $totalAgent,
                'superior' => $superior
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
     * GET /api/finance/withdraw
     * 获取提现列表
     */
    public function withdrawAction()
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
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $address = trim($this->getRequest()->getQuery('address', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $operator = trim($this->getRequest()->getQuery('operator', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT w.*, u.account, u.username, u.agent_id, u.parents_id 
                FROM withdraw_record w 
                LEFT JOIN users u ON w.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND w.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND (u.account LIKE '%" . $usernameEscaped . "%' OR u.username LIKE '%" . $usernameEscaped . "%' OR w.username LIKE '%" . $usernameEscaped . "%') ";
        }

        // 币种筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND w.coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 提币地址筛选
        if ($address) {
            $addressEscaped = $GLOBALS['db']->escape_string($address);
            $sql .= " AND w.address LIKE '%" . $addressEscaped . "%' ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND w.status = " . $status . " ";
        }

        // 操作人筛选（如果有 operator 字段）
        if ($operator) {
            $operatorEscaped = $GLOBALS['db']->escape_string($operator);
            $sql .= " AND w.operator LIKE '%" . $operatorEscaped . "%' ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND w.created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND w.created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT w.*, u.account, u.username, u.agent_id, u.parents_id', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY w.created_at DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 批量获取用户信息（包括代理信息和层级）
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
            $username = $userInfo['account'] ?? $userInfo['username'] ?? $row['username'] ?? '';
            
            // 获取代理信息
            $totalAgent = '-';
            $superior = '-';
            $level = 1; // 简化处理，实际可能需要递归计算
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

            // 格式化审核时间
            $checkTime = null;
            if (isset($row['check_time']) && $row['check_time']) {
                $checkTime = date('Y-m-d H:i:s', $row['check_time']);
            } elseif (isset($row['updated_at']) && $row['updated_at'] && $row['status'] != 0) {
                $checkTime = $row['updated_at'];
            }

            // 生成订单号（如果没有 order_number 字段，使用 ID）
            $orderNumber = $row['order_number'] ?? '#' . $row['id'];

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'orderNumber' => $orderNumber,
                'title' => '提币',
                'address' => $row['address'] ?? '',
                'addressType' => $row['address_type'] ? (int) $row['address_type'] : null,
                'totalAmount' => (string) ($row['total_amount'] ?? '0.00'),
                'amount' => (string) ($row['amount'] ?? '0.00'),
                'withdrawalFee' => (string) ($row['withdrawal_fee'] ?? '0.00'),
                'status' => (int) ($row['status'] ?? 0),
                'remark' => $row['remark'] ?? null,
                'checkTime' => $checkTime,
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'coinName' => $row['coin_name'] ?? '',
                'addressNote' => $row['address_note'] ?? null,
                'hash' => $row['hash'] ?? null,
                'createTime' => $row['created_at'] ?? '',
                'updateTime' => $row['updated_at'] ?? '',
                'level' => $level,
                'totalAgent' => $totalAgent,
                'superior' => $superior,
                'method' => $row['method'] ?? '线上' // 如果没有方式字段，默认显示"线上"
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
     * GET /api/finance/account-change
     * 获取账变列表
     */
    public function accountChangeAction()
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
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $accountType = trim($this->getRequest()->getQuery('accountType', ''));
        $logType = trim($this->getRequest()->getQuery('logType', ''));
        $richType = trim($this->getRequest()->getQuery('richType', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT l.*, u.account, u.username, u.agent_id, u.parents_id 
                FROM user_wallet_logs l 
                LEFT JOIN users u ON l.user_id = u.user_id 
                WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND l.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        $searchUserIds = [];
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $userSearchSql = "SELECT user_id FROM users WHERE account LIKE '%" . $usernameEscaped . "%' OR username LIKE '%" . $usernameEscaped . "%'";
            $userSearchList = $GLOBALS['db']->getAll($userSearchSql);
            if (is_array($userSearchList) && !empty($userSearchList)) {
                foreach ($userSearchList as $u) {
                    $searchUserIds[] = intval($u['user_id']);
                }
            }
            if (!empty($searchUserIds)) {
                $userIdsStr = implode(',', $searchUserIds);
                $sql .= " AND l.user_id IN (" . $userIdsStr . ") ";
            } elseif ($username) {
                // 如果没有找到用户，添加一个不可能的条件
                $sql .= " AND 1=0 ";
            }
        }

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND l.coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 账户类型筛选
        if ($accountType !== '') {
            $accountType = intval($accountType);
            if ($accountType > 0) {
                $sql .= " AND l.account_type = " . $accountType . " ";
            }
        }

        // 流水类型筛选
        if ($logType) {
            $logTypeEscaped = $GLOBALS['db']->escape_string($logType);
            $sql .= " AND l.log_type LIKE '%" . $logTypeEscaped . "%' ";
        }

        // 资产类型筛选
        if ($richType) {
            $richTypeEscaped = $GLOBALS['db']->escape_string($richType);
            $sql .= " AND l.rich_type LIKE '%" . $richTypeEscaped . "%' ";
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
        $countSql = str_replace('SELECT l.*, u.account, u.username, u.agent_id, u.parents_id', 'SELECT COUNT(*) as total', $sql);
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

        // 批量获取用户信息（包括代理信息和层级）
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
            $level = 1; // 简化处理，实际可能需要递归计算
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

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'sUserId' => (int) ($row['s_user_id'] ?? 0),
                'username' => $username,
                'accountType' => (int) ($row['account_type'] ?? 1),
                'subAccount' => $row['sub_account'] ? (int) $row['sub_account'] : null,
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'coinName' => $row['coin_name'] ?? '',
                'richType' => $row['rich_type'] ?? '',
                'amount' => (string) ($row['amount'] ?? '0.00000000'),
                'logType' => $row['log_type'] ?? '',
                'logNote' => $row['log_note'] ?? null,
                'beforeBalance' => (string) ($row['before_balance'] ?? '0.00000000'),
                'afterBalance' => (string) ($row['after_balance'] ?? '0.00000000'),
                'logableId' => $row['logable_id'] ? (int) $row['logable_id'] : null,
                'logableType' => $row['logable_type'] ?? null,
                'ts' => $row['ts'] ? (int) $row['ts'] : null,
                'createTime' => $row['created_at'] ?? '',
                'updateTime' => $row['updated_at'] ?? '',
                'level' => $level,
                'totalAgent' => $totalAgent,
                'superior' => $superior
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
     * GET /api/finance/commission
     * 获取返佣列表
     */
    public function commissionAction()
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
        $title = trim($this->getRequest()->getQuery('title', ''));
        $commissionType = trim($this->getRequest()->getQuery('commissionType', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 commission 或 commission_record
        // 如果表名不同，请修改这里的表名
        $tableName = 'commission'; // 可以根据实际情况修改为 commission_record 或其他表名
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

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND c.title LIKE '%" . $titleEscaped . "%' ";
        }

        // 返佣类型筛选
        if ($commissionType) {
            $commissionTypeEscaped = $GLOBALS['db']->escape_string($commissionType);
            $sql .= " AND c.commission_type LIKE '%" . $commissionTypeEscaped . "%' ";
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

        // 批量获取用户信息（包括代理信息和层级）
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
            $level = 1; // 简化处理，实际可能需要递归计算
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
                'title' => $row['title'] ?? $row['name'] ?? '',
                'commissionType' => $row['commission_type'] ?? $row['type'] ?? $row['rebate_type'] ?? '',
                'amount' => (string) ($row['amount'] ?? $row['commission_amount'] ?? $row['rebate_amount'] ?? '0.00'),
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? '',
                'level' => $level,
                'totalAgent' => $totalAgent,
                'superior' => $superior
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

