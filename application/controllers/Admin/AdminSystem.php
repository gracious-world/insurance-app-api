<?php

class AdminSystemController extends BaseApiController
{
    /**
     * GET /api/admin-system/admin-list
     * 获取管理员列表 
     */
    public function adminListAction()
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
        $username = trim($this->getRequest()->getQuery('username', ''));
        $role = trim($this->getRequest()->getQuery('role', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));

        // 构建查询SQL - 使用 admin_users 表
        $tableName = 'admin_users';
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 用户名筛选
        if ($username) {
            $usernameEscaped = $GLOBALS['db']->escape_string($username);
            $sql .= " AND username LIKE '%" . $usernameEscaped . "%' ";
        }

        // 角色筛选 - 根据 group_id 或 role_id 判断
        if ($role) {
            if ($role === '管理员') {
                $sql .= " AND (group_id <= 99 OR role_id = 2) ";
            } elseif ($role === '超级管理员') {
                $sql .= " AND (group_id = 1 OR role_id = 1) ";
            }
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND status = " . $status . " ";
        }

        // 获取总数
        $countSql = str_replace("SELECT *", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            // 根据 group_id 或 role_id 判断角色
            $groupId = (int) ($row['group_id'] ?? 0);
            $roleId = (int) ($row['role_id'] ?? 0);
            $role = '管理员';
            if ($groupId === 1 || $roleId === 1) {
                $role = '超级管理员';
            }

            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'role' => $role,
                'username' => $row['username'] ?? '',
                'googleToken' => '', // 默认不显示，需要调用显示接口
                'nickname' => $row['nickname'] ?? $row['name'] ?? '',
                'remark' => $row['remark'] ?? $row['note'] ?? $row['description'] ?? '',
                'status' => (int) ($row['status'] ?? 1),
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
     * GET /api/admin-system/admin-list/{id}/token
     * 显示谷歌令牌
     */
    public function adminListTokenAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        // 从 admin_users 表获取谷歌令牌
        $sql = "SELECT google_token, google_secret FROM admin_users WHERE id = " . $id . " LIMIT 1";
        $row = $GLOBALS['db']->getRow($sql);

        if (!$row) {
            return $this->error('管理员不存在');
        }

        // 返回令牌（可能是 google_token 或 google_secret）
        $token = $row['google_token'] ?? $row['google_secret'] ?? '';
        return $this->success([
            'token' => $token
        ]);
    }

    /**
     * POST /api/admin-system/admin-list/{id}/reset-token
     * 重置谷歌令牌
     */
    public function adminListResetTokenAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        try {
            // 生成新的密钥（32位随机字符串）
            $newToken = bin2hex(random_bytes(16));

            // 更新 admin_users 表
            $updateSql = "UPDATE admin_users SET 
                google_token = '" . $GLOBALS['db']->escape_string($newToken) . "',
                updated_at = NOW()
                WHERE id = " . $id;
            $GLOBALS['db']->query($updateSql);

            return $this->success([], '密钥重置成功');
        } catch (Exception $e) {
            return $this->error('密钥重置失败: ' . $e->getMessage());
        }
    }

    /**
     * DELETE /api/admin-system/admin-list/{id}
     * 删除管理员（软删除）
     */
    public function adminListDeleteAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        // 不能删除自己
        if ($id == $adminId) {
            return $this->error('不能删除自己');
        }

        try {
            // 检查表是否有 deleted_at 字段
            $checkSql = "SHOW COLUMNS FROM admin_users LIKE 'deleted_at'";
            $hasDeletedAt = $GLOBALS['db']->getRow($checkSql);

            if ($hasDeletedAt) {
                // 软删除
                $deleteSql = "UPDATE admin_users SET deleted_at = NOW() WHERE id = " . $id;
            } else {
                // 物理删除（不推荐，建议使用软删除）
                $deleteSql = "DELETE FROM admin_users WHERE id = " . $id;
            }

            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * GET /api/admin-system/ip-blacklist
     * 获取IP黑名单列表
     */
    public function ipBlacklistAction()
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
        $ip = trim($this->getRequest()->getQuery('ip', ''));
        $type = trim($this->getRequest()->getQuery('type', ''));

        // 构建查询SQL - 假设表名为 ip_blacklist
        $tableName = 'ip_blacklist'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // IP筛选
        if ($ip) {
            $ipEscaped = $GLOBALS['db']->escape_string($ip);
            $sql .= " AND ip LIKE '%" . $ipEscaped . "%' ";
        }

        // 类型筛选
        if ($type !== '') {
            $type = intval($type);
            $sql .= " AND type = " . $type . " ";
        }

        // 获取总数
        $countSql = str_replace("SELECT *", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'ip' => $row['ip'] ?? $row['ip_address'] ?? '',
                'type' => (int) ($row['type'] ?? 1), // 1=IP, 2=IP段
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? $row['add_time'] ?? ''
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
     * DELETE /api/admin-system/ip-blacklist/{id}
     * 删除IP黑名单（软删除）
     */
    public function ipBlacklistDeleteAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 从路由参数获取ID
        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        // 假设表名为 ip_blacklist
        $tableName = 'ip_blacklist'; // 可以根据实际情况修改

        try {
            // 检查表是否有 deleted_at 字段
            $checkSql = "SHOW COLUMNS FROM {$tableName} LIKE 'deleted_at'";
            $hasDeletedAt = $GLOBALS['db']->getRow($checkSql);

            if ($hasDeletedAt) {
                // 软删除
                $deleteSql = "UPDATE {$tableName} SET deleted_at = NOW() WHERE id = " . $id;
            } else {
                // 物理删除
                $deleteSql = "DELETE FROM {$tableName} WHERE id = " . $id;
            }

            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * GET /api/admin-system/admin-log
     * 获取后台操作记录列表
     */
    public function adminLogAction()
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
        $operator = trim($this->getRequest()->getQuery('operator', ''));
        $content = trim($this->getRequest()->getQuery('content', ''));
        $ip = trim($this->getRequest()->getQuery('ip', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 admin_log 或 admin_logs
        $tableName = 'admin_log'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 操作人筛选
        if ($operator) {
            $operatorEscaped = $GLOBALS['db']->escape_string($operator);
            $sql .= " AND operator LIKE '%" . $operatorEscaped . "%' ";
        }

        // 操作内容筛选
        if ($content) {
            $contentEscaped = $GLOBALS['db']->escape_string($content);
            $sql .= " AND content LIKE '%" . $contentEscaped . "%' ";
        }

        // IP筛选
        if ($ip) {
            $ipEscaped = $GLOBALS['db']->escape_string($ip);
            $sql .= " AND ip LIKE '%" . $ipEscaped . "%' ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT *", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'operator' => $row['operator'] ?? $row['admin_name'] ?? $row['username'] ?? '',
                'content' => $row['content'] ?? $row['action'] ?? $row['description'] ?? '',
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? $row['log_time'] ?? '',
                'ip' => $row['ip'] ?? $row['ip_address'] ?? '',
                'device' => $row['device'] ?? $row['user_agent'] ?? $row['ua'] ?? ''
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
     * GET /api/admin-system/send-log
     * 获取发送记录列表
     */
    public function sendLogAction()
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
        $account = trim($this->getRequest()->getQuery('account', ''));
        $type = trim($this->getRequest()->getQuery('type', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 send_log 或 sms_log 或 email_log
        // 如果短信和邮件是分开的表，可能需要 UNION 查询
        $tableName = 'send_log'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 账号筛选
        if ($account) {
            $accountEscaped = $GLOBALS['db']->escape_string($account);
            $sql .= " AND account LIKE '%" . $accountEscaped . "%' ";
        }

        // 类型筛选：1短信，2邮件
        if ($type !== '') {
            $type = intval($type);
            $sql .= " AND type = " . $type . " ";
        }

        // 状态筛选：0失败，1成功
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND status = " . $status . " ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND created_at >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND created_at <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace("SELECT *", 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $records = [];
        foreach ($list as $row) {
            // 字段映射 - 根据实际表结构调整字段名
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'account' => $row['account'] ?? $row['phone'] ?? $row['email'] ?? $row['mobile'] ?? '',
                'code' => $row['code'] ?? $row['verify_code'] ?? $row['verification_code'] ?? '',
                'type' => (int) ($row['type'] ?? 1), // 1=短信，2=邮件
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? $row['send_time'] ?? '',
                'status' => (int) ($row['status'] ?? 1), // 0=失败，1=成功
                'failReason' => $row['fail_reason'] ?? $row['failReason'] ?? $row['error_msg'] ?? $row['error_message'] ?? ''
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

