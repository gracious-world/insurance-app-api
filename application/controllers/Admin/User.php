<?php

class UserController extends BaseApiController
{
    /**
     * GET /api/user/list
     * 获取用户列表
     */
     public function listAction()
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
        $userType = trim($this->getRequest()->getQuery('userType', ''));
        $accountType = trim($this->getRequest()->getQuery('accountType', ''));
        $rechargeUser = trim($this->getRequest()->getQuery('rechargeUser', ''));
        $sort = trim($this->getRequest()->getQuery('sort', ''));
        $updateTime = trim($this->getRequest()->getQuery('updateTime', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $level = trim($this->getRequest()->getQuery('level', ''));
        $hierarchy = trim($this->getRequest()->getQuery('hierarchy', ''));
        $minBalance = trim($this->getRequest()->getQuery('minBalance', ''));
        $maxBalance = trim($this->getRequest()->getQuery('maxBalance', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));
        $conditionType = trim($this->getRequest()->getQuery('conditionType', ''));
        $userId = trim($this->getRequest()->getQuery('userId', ''));

        // 构建查询SQL
        $sql = "SELECT * FROM users WHERE 1=1 "; 

        // 条件搜索
        if ($conditionType && $userId) {
            switch ($conditionType) {
                case 'username':
                    $sql .= " AND username LIKE '%" . $GLOBALS['db']->escape_string($userId) . "%' ";
                    break;
                case 'email':
                    $sql .= " AND email LIKE '%" . $GLOBALS['db']->escape_string($userId) . "%' ";
                    break;
                case 'phone':
                    $sql .= " AND phone LIKE '%" . $GLOBALS['db']->escape_string($userId) . "%' ";
                    break;
                default:
                    if (is_numeric($userId)) {
                        $sql .= " AND user_id = " . intval($userId) . " ";
                    } else {
                        $sql .= " AND username LIKE '%" . $GLOBALS['db']->escape_string($userId) . "%' ";
                    }
            }
        } elseif ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND user_id = " . intval($userId) . " ";
            } else {
                $sql .= " AND username LIKE '%" . $GLOBALS['db']->escape_string($userId) . "%' ";
            }
        }

        // 用户类型筛选
        if ($userType !== '') {
            // 根据实际业务逻辑添加筛选条件
        }

        // 状态筛选
        if ($status !== '') {
            $sql .= " AND status = '" . intval($status) . "' ";
        }

        // 等级筛选
        if ($level !== '') {
            $sql .= " AND level = '" . intval($level) . "' ";
        }

        // 余额区间筛选（如果 users 表有 balance 字段）
        // 如果没有 balance 字段，需要单独查询 users_data 表或移除此筛选
        if ($minBalance !== '') {
            $sql .= " AND balance >= " . floatval($minBalance) . " ";
        }
        if ($maxBalance !== '') {
            $sql .= " AND balance <= " . floatval($maxBalance) . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $sql .= " AND created_at >= '" . $startDate . "' ";
        }
        if ($endDate) {
            $sql .= " AND created_at <= '" . $endDate . " 23:59:59' ";
        }

        // 获取总数（在添加排序和分页之前）
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序
        $orderBy = " ORDER BY user_id DESC ";
        if ($sort === 'register_time') {
            $orderBy = " ORDER BY created_at DESC ";
        } elseif ($sort === 'balance') {
            $orderBy = " ORDER BY balance DESC ";
        }

        // 添加排序和分页
        $sql .= $orderBy;
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            $records[] = [
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $row['username'] ?? '',
                'email' => $row['email'] ?? '',
                'phone' => $row['phone'] ?? '',
                'status' => (string) ($row['status'] ?? '0'),
                'level' => (string) ($row['level'] ?? '0'),
                'balance' => floatval($row['balance'] ?? 0),
                'totalRecharge' => floatval($row['total_recharge'] ?? 0),
                'totalWithdraw' => floatval($row['total_withdraw'] ?? 0),
                'registerTime' => $row['created_at'] ?? '',
                'lastLoginTime' => $row['last_login_time'] ?? '',
                // 其他字段可以根据实际表结构添加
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
     * GET /api/user/real/list
     * 获取用户实名列表
     */
    public function realListAction()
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
        $userType = trim($this->getRequest()->getQuery('userType', ''));
        $accountType = trim($this->getRequest()->getQuery('accountType', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $username = trim($this->getRequest()->getQuery('username', ''));
        $idNumber = trim($this->getRequest()->getQuery('idNumber', ''));
        $realName = trim($this->getRequest()->getQuery('realName', ''));

        // 状态映射：前端 pending/approved/rejected -> 后端 1/2/3
        // user_auth.status: 0未认证,1待审核,2已通过,3已驳回
        $statusMap = [
            'pending' => '1',    // 待审核
            'approved' => '2',   // 已通过
            'rejected' => '3'    // 已驳回
        ];
        $dbStatus = '';
        if ($status && isset($statusMap[$status])) {
            $dbStatus = $statusMap[$status];
        }

        // 构建查询条件（支持用户名、真实姓名、证件号码搜索）
        // 如果通过用户名搜索，需要先查询 users 表获取 user_id
        $searchUsername = '';
        $searchUserIds = [];
        
        if ($username) {
            // 先尝试通过用户名查询 users 表（支持 account, username, phone, email）
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $userSearchSql = "SELECT user_id FROM users WHERE account LIKE '%" . $usernameEscaped . "%' OR username LIKE '%" . $usernameEscaped . "%' OR phone LIKE '%" . $usernameEscaped . "%' OR email LIKE '%" . $usernameEscaped . "%'";
            $userSearchList = $GLOBALS['db']->getAll($userSearchSql);
            if (is_array($userSearchList) && !empty($userSearchList)) {
                foreach ($userSearchList as $u) {
                    $searchUserIds[] = intval($u['user_id']);
                }
            }
            // 如果找到用户，使用 user_id 列表搜索；否则使用用户名作为真实姓名或证件号搜索
            if (empty($searchUserIds)) {
                $searchUsername = $username;
            }
        } elseif ($realName) {
            $searchUsername = $realName;
        } elseif ($idNumber) {
            $searchUsername = $idNumber;
        }

        // 获取总数
        $totalRow = users::getCountRealUsers($searchUsername, $dbStatus, $searchUserIds);
        $total = (int) ($totalRow['counts'] ?? 0);

        // 获取列表数据
        $list = users::getRealUsers($searchUsername, $dbStatus, $start, $size, $searchUserIds);
        if (!is_array($list)) {
            $list = [];
        }

        // 批量获取用户信息（避免循环中重复查询）
        $userIds = [];
        foreach ($list as $row) {
            if (isset($row['user_id']) && $row['user_id']) {
                $userIds[] = intval($row['user_id']);
            }
        }
        $userMap = [];
        if (!empty($userIds)) {
            $userIdsStr = implode(',', array_unique($userIds));
            $userSql = "SELECT user_id, account, username, phone, email FROM users WHERE user_id IN (" . $userIdsStr . ")";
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
            // 获取操作人信息（user_auth 表没有 operator_id，可以从 updated_at 判断是否有操作）
            $operator = '';
            // 如果 updated_at 和 created_at 不同，说明有更新操作，但无法确定操作人
            // 可以根据实际需求调整

            // 状态映射：后端 1/2/3 -> 前端 pending/approved/rejected
            // user_auth.status: 0未认证,1待审核,2已通过,3已驳回
            $frontendStatus = 'pending';
            if (isset($row['status'])) {
                if ($row['status'] == '2') {
                    $frontendStatus = 'approved';
                } elseif ($row['status'] == '3') {
                    $frontendStatus = 'rejected';
                } elseif ($row['status'] == '1') {
                    $frontendStatus = 'pending';
                }
            }

            // 从批量查询的结果中获取用户信息
            $userInfo = $userMap[$row['user_id']] ?? null;
            $username = $userInfo['account'] ?? $userInfo['username'] ?? '';
            $totalAgent = '-';
            $superior = '-';
            // 根据实际表结构获取总代和上级信息
            if ($userInfo) {
                // 获取代理信息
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

            // 证件类型映射
            $idTypeMap = [
                '1' => '身份证',
                '2' => '护照',
                '3' => '驾驶证',
                // 根据实际需求添加其他类型
            ];
            $idType = $idTypeMap[$row['type'] ?? '1'] ?? '身份证';

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'totalAgent' => $totalAgent,
                'superior' => $superior,
                'status' => $frontendStatus,
                'idType' => $idType,
                'realName' => $row['realname'] ?? '',
                'idNumber' => $row['id_card'] ?? '',
                'idFrontImage' => $row['front_img'] ?? '',
                'idBackImage' => $row['back_img'] ?? '',
                'rejectReason' => $row['remark'] ?? '',
                'operator' => $operator,
                'updateTime' => $row['updated_at'] ?? $row['created_at'] ?? '',
                'createTime' => $row['created_at'] ?? ''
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
     * POST /api/user/real/approve
     * 审核通过实名认证
     */
    public function realApproveAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取参数
        $id = (int) $this->getJsonParam('id', 0);
        if (!$id) {
            return $this->error('参数错误：缺少 id');
        }

        // 检查记录是否存在
        $sql = "SELECT * FROM user_auth WHERE id = " . intval($id);
        $record = $GLOBALS['db']->getRow($sql);
        if (!$record) {
            return $this->error('记录不存在');
        }

        // 更新审核状态为通过（status: 2已通过）
        // 同时更新审核时间和备注
        $updateSql = "UPDATE user_auth SET status = '2', check_time = NOW(), updated_at = NOW() WHERE id = " . intval($id);
        $result = $GLOBALS['db']->query($updateSql);

        if ($result) {
            // 同时更新 users 表的 user_auth_level 字段（2高级认证）
            $updateUserSql = "UPDATE users SET user_auth_level = '2' WHERE user_id = " . intval($record['user_id']);
            $GLOBALS['db']->query($updateUserSql);

            return $this->success(['message' => '审核通过成功']);
        } else {
            return $this->error('审核失败');
        }
    }

    /**
     * POST /api/user/real/reject
     * 审核驳回实名认证
     */
    public function realRejectAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取参数
        $id = (int) $this->getJsonParam('id', 0);
        $reason = trim($this->getJsonParam('reason', ''));
        
        if (!$id) {
            return $this->error('参数错误：缺少 id');
        }
        if (!$reason) {
            return $this->error('参数错误：缺少驳回原因');
        }

        // 检查记录是否存在
        $sql = "SELECT * FROM user_auth WHERE id = " . intval($id);
        $record = $GLOBALS['db']->getRow($sql);
        if (!$record) {
            return $this->error('记录不存在');
        }

        // 更新审核状态为驳回（status: 3已驳回）
        // 同时保存驳回原因到 remark 字段
        $reasonEscaped = $GLOBALS['db']->escape_string($reason);
        $updateSql = "UPDATE user_auth SET status = '3', remark = '" . $reasonEscaped . "', updated_at = NOW() WHERE id = " . intval($id);
        $result = $GLOBALS['db']->query($updateSql);

        if ($result) {
            return $this->success(['message' => '驳回成功']);
        } else {
            return $this->error('驳回失败');
        }
    }

    /**
     * GET /api/user/message
     * 获取用户站内信列表
     */
    public function messageAction()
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
        $content = trim($this->getRequest()->getQuery('content', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $type = trim($this->getRequest()->getQuery('type', ''));

        // 构建查询SQL
        $sql = "SELECT * FROM user_message WHERE status != '2' "; // 排除软删除的记录

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND username LIKE '%" . $usernameEscaped . "%' ";
        }

        // 内容筛选（模糊搜索）
        if ($content) {
            $contentEscaped = $GLOBALS['db']->escape_string($content);
            $sql .= " AND (title LIKE '%" . $contentEscaped . "%' OR content LIKE '%" . $contentEscaped . "%') ";
        }

        // 状态筛选：0未读 1已读
        if ($status !== '') {
            $sql .= " AND status = '" . intval($status) . "' ";
        }

        // 类型筛选：1后台发送，0用户
        if ($type !== '') {
            $sql .= " AND type = '" . intval($type) . "' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY created_at DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            // 获取发送人信息（如果是后台发送）
            $sendUserName = '';
            if (isset($row['send_user_id']) && $row['send_user_id'] && $row['type'] == '1') {
                $adminSql = "SELECT username FROM admin_users WHERE id = " . intval($row['send_user_id']);
                $adminRow = $GLOBALS['db']->getRow($adminSql);
                $sendUserName = $adminRow['username'] ?? '';
            }

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $row['username'] ?? '',
                'title' => $row['title'] ?? '',
                'content' => $row['content'] ?? '',
                'sendUserId' => (int) ($row['send_user_id'] ?? 0),
                'sendUserName' => $sendUserName,
                'type' => (int) ($row['type'] ?? 1),
                'status' => (int) ($row['status'] ?? 0),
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
     * POST /api/user/message
     * 创建站内信
     */
    public function messageCreateAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取参数
        $userId = (int) $this->getJsonParam('userId', 0);
        $title = trim($this->getJsonParam('title', ''));
        $content = trim($this->getJsonParam('content', ''));

        // 参数验证
        if (!$userId) {
            return $this->error('参数错误：缺少用户ID');
        }
        if (!$title) {
            return $this->error('参数错误：缺少标题');
        }
        if (!$content) {
            return $this->error('参数错误：缺少内容');
        }

        // 验证用户是否存在
        $userSql = "SELECT user_id, account, username FROM users WHERE user_id = " . intval($userId);
        $userRow = $GLOBALS['db']->getRow($userSql);
        if (!$userRow) {
            return $this->error('用户不存在');
        }

        // 转义参数
        $titleEscaped = $GLOBALS['db']->escape_string($title);
        $contentEscaped = $GLOBALS['db']->escape_string($content);
        $usernameEscaped = $GLOBALS['db']->escape_string($userRow['username'] ?? $userRow['account'] ?? '');

        // 插入站内信
        $insertSql = "INSERT INTO user_message (user_id, username, title, content, send_user_id, type, status, created_at, updated_at) 
                      VALUES (" . intval($userId) . ", '" . $usernameEscaped . "', '" . $titleEscaped . "', '" . $contentEscaped . "', " . intval($adminId) . ", 1, 0, NOW(), NOW())";
        
        $result = $GLOBALS['db']->query($insertSql);

        if ($result) {
            return $this->success(['message' => '创建成功', 'id' => $GLOBALS['db']->lastInsertId()]);
        } else {
            return $this->error('创建失败');
        }
    }

    /**
     * GET /api/user/wallet
     * 获取用户钱包地址列表
     */
    public function walletAction()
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
        $coinId = trim($this->getRequest()->getQuery('coinId', ''));
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $walletAddress = trim($this->getRequest()->getQuery('walletAddress', ''));
        $searchText1 = trim($this->getRequest()->getQuery('searchText1', ''));
        $searchText = trim($this->getRequest()->getQuery('searchText', ''));
        // 构建查询SQL
        $sql = "SELECT w.*, u.account, u.username FROM user_wallet w LEFT JOIN users u ON w.user_id = u.user_id WHERE 1=1 ";

        // 用户名筛选（需要先查询用户ID）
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
                $sql .= " AND w.user_id IN (" . $userIdsStr . ") ";
            } elseif ($username) {
                // 如果没有找到用户，添加一个不可能的条件
                $sql .= " AND 1=0 ";
            }
        }

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND w.coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 查找内容（钱包地址或其他）
        if ($searchText1 == '1') {
            $searchTextEscaped = $GLOBALS['db']->escape_string($searchText);
            $sql .= " AND (w.wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.omni_wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.trx_wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.coin_name LIKE '%" . $searchTextEscaped . "%') ";
        } else if ($searchText1 == '2') {
            $searchTextEscaped = $GLOBALS['db']->escape_string($searchText);
            $sql .= " AND (w.wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.omni_wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.trx_wallet_address LIKE '%" . $searchTextEscaped . "%' OR w.coin_name LIKE '%" . $searchTextEscaped . "%') ";
        }
        
        // 注意：userType、accountType、status 筛选暂时不实现，因为 user_wallet 表没有这些字段
        // 如果需要这些筛选，需要关联 users 表进行筛选

        // 获取总数
        $countSql = str_replace('SELECT w.*, u.account, u.username', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY w.wallet_id DESC ";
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
            $username = $userInfo['account'] ?? $userInfo['username'] ?? $row['username'] ?? $row['account'] ?? '';
            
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

            $records[] = [
                'walletId' => (int) ($row['wallet_id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'coinName' => $row['coin_name'] ?? '',
                'omniWalletAddress' => $row['omni_wallet_address'] ?? '',
                'trxWalletAddress' => $row['trx_wallet_address'] ?? '',
                'walletAddress' => $row['wallet_address'] ?? '',
                'totalAgent' => $totalAgent,
                'superior' => $superior,
                'usableBalance' => (string) ($row['usable_balance'] ?? '0.00000000'),
                'freezeBalance' => (string) ($row['freeze_balance'] ?? '0.00000000'),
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
     * GET /api/user/logs
     * 获取用户钱包日志列表
     */
    public function walletLogsAction()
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
        $coinId = trim($this->getRequest()->getQuery('coinId', ''));
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $accountType = trim($this->getRequest()->getQuery('accountType', ''));
        $logType = trim($this->getRequest()->getQuery('logType', ''));
        $richType = trim($this->getRequest()->getQuery('richType', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT l.*, u.account, u.username FROM user_wallet_logs l LEFT JOIN users u ON l.user_id = u.user_id WHERE 1=1 ";

        // 用户ID筛选
        if ($userId) {
            if (is_numeric($userId)) {
                $sql .= " AND l.user_id = " . intval($userId) . " ";
            }
        }

        // 用户名筛选（需要先查询用户ID）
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

        // 币种ID筛选
        if ($coinId) {
            if (is_numeric($coinId)) {
                $sql .= " AND l.coin_id = " . intval($coinId) . " ";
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
        $countSql = str_replace('SELECT l.*, u.account, u.username', 'SELECT COUNT(*) as total', $sql);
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
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'sUserId' => (int) ($row['s_user_id'] ?? 0),
                'username' => $row['username'] ?? $row['account'] ?? '',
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
}

