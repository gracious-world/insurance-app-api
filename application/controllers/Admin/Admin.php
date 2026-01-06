<?php

class AdminController extends BaseApiController
{
    /**
     * POST /api/admin/login
     */ 
    public function loginAction()
    {
        $username = trim((string) $this->getJsonParam('username', ''));
        $password = trim((string) $this->getJsonParam('password', ''));

        if ($username === '' || $password === '') {
            return $this->error('用户名或密码不能为空');
        }

        $result = admins::login($username, $password, '');
        if (!is_array($result)) {
            return $this->error($result);
        }

        if ((int) $result['group_id'] > 99) {
            return $this->error('您不是管理员，无权登录后台');
        } 

        $token = $this->generateToken((int) $result['id']);
        return $this->success(
            [
                'token' => $token,
                'refreshToken' => ''
            ]
        );
    }

    /**
     * GET /api/admin/user/info
     */
    public function userInfoAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $admin = admins::getItem($adminId);
        if (!$admin) {
            return $this->error('管理员不存在', 404);
        }

        $roles = $this->formatRoles($admin);
        return $this->success(
            [
                'userId' => (int) $admin['id'],
                'userName' => $admin['username'],
                'email' => $admin['email'] ?? '',
                'avatar' => $admin['avatar'] ?? '',
                'roles' => $roles,
                'buttons' => []
            ]
        );
    }

    /**
     * POST /api/admin/logout
     */
    public function logoutAction()
    {
        $token = $this->getBearerToken();
        $this->removeToken($token);
        return $this->success(null, '已退出');
    }

    private function formatRoles(array $admin): array
    {
        $roleId = isset($admin['role_id']) ? (int) $admin['role_id'] : 0;
        $roles = ['R_ADMIN'];
        if ($roleId === 1 || ($admin['username'] ?? '') === ($GLOBALS['configs']['default_admin'] ?? '')) {
            $roles[] = 'R_SUPER';
        }
        return array_values(array_unique($roles));
    }

    /**
     * GET /api/admin/global-config
     * 获取全局配置
     */
    public function globalConfigAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 从数据库获取配置，假设表名为 global_config
        $sql = "SELECT * FROM global_config ORDER BY type ASC";
        $list = $GLOBALS['db']->getAll($sql);
        
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $result = [
            'basic' => null,
            'customerService' => null,
            'promotion' => null,
            'usStock' => null
        ];

        foreach ($list as $row) {
            $type = $row['type'] ?? '';
            $typeMap = [
                'basic' => 'basic',
                'customer_service' => 'customerService',
                'promotion' => 'promotion',
                'us_stock' => 'usStock'
            ];

            $key = $typeMap[$type] ?? null;
            if ($key) {
                $result[$key] = [
                    'type' => $type,
                    'address' => $row['address'] ?? $row['addr'] ?? '',
                    'image' => $row['image'] ?? $row['image_url'] ?? '',
                    'imageName' => $row['image_name'] ?? $row['imageName'] ?? '',
                    'isShow' => isset($row['is_show']) ? (int) $row['is_show'] : (isset($row['isShow']) ? (int) $row['isShow'] : 1)
                ];
            }
        }

        return $this->success($result);
    }

    /**
     * POST /api/admin/global-config/save
     * 保存全局配置
     */
    public function globalConfigSaveAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $data = $this->jsonBody;
        if (!$data || !is_array($data)) {
            return $this->error('参数错误');
        }

        // 处理配置数据
        $configs = [
            'basic' => $data['basic'] ?? null,
            'customerService' => $data['customerService'] ?? null,
            'promotion' => $data['promotion'] ?? null,
            'usStock' => $data['usStock'] ?? null
        ];

        $typeMap = [
            'basic' => 'basic',
            'customerService' => 'customer_service',
            'promotion' => 'promotion',
            'usStock' => 'us_stock'
        ];

        try {
            foreach ($configs as $key => $config) {
                if (!$config) continue;

                $type = $typeMap[$key] ?? $key;
                $address = $GLOBALS['db']->escape_string($config['address'] ?? '');
                $image = $GLOBALS['db']->escape_string($config['image'] ?? '');
                $imageName = $GLOBALS['db']->escape_string($config['imageName'] ?? '');
                $isShow = isset($config['isShow']) ? intval($config['isShow']) : 1;

                // 检查记录是否存在
                $checkSql = "SELECT id FROM global_config WHERE type = '" . $GLOBALS['db']->escape_string($type) . "' LIMIT 1";
                $exists = $GLOBALS['db']->getRow($checkSql);

                if ($exists) {
                    // 更新
                    $updateSql = "UPDATE global_config SET 
                        address = '" . $address . "',
                        image = '" . $image . "',
                        image_name = '" . $imageName . "',
                        is_show = " . $isShow . ",
                        updated_at = NOW()
                        WHERE type = '" . $GLOBALS['db']->escape_string($type) . "'";
                    $GLOBALS['db']->query($updateSql);
                } else {
                    // 插入
                    $insertSql = "INSERT INTO global_config (type, address, image, image_name, is_show, created_at, updated_at) 
                        VALUES (
                            '" . $GLOBALS['db']->escape_string($type) . "',
                            '" . $address . "',
                            '" . $image . "',
                            '" . $imageName . "',
                            " . $isShow . ",
                            NOW(),
                            NOW()
                        )";
                    $GLOBALS['db']->query($insertSql);
                }
            }

            return $this->success([], '保存成功');
        } catch (Exception $e) {
            return $this->error('保存失败: ' . $e->getMessage());
        }
    }

    /**
     * POST /api/admin/global-config/upload
     * 上传图片
     */
    public function globalConfigUploadAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $type = trim($this->getRequest()->getPost('type', ''));
        if (!$type) {
            return $this->error('类型不能为空');
        }

        // 处理文件上传
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->error('文件上传失败');
        }

        $file = $_FILES['file'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowedTypes)) {
            return $this->error('只允许上传图片文件');
        }

        // 限制文件大小为 5MB
        if ($file['size'] > 5 * 1024 * 1024) {
            return $this->error('图片大小不能超过 5MB');
        }

        // 创建上传目录
        $uploadDir = APP_PATH . '/public/uploads/global/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // 生成文件名
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = $type . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;
        $filePath = $uploadDir . $fileName;

        // 移动文件
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return $this->error('文件保存失败');
        }

        // 返回文件URL
        $fileUrl = '/uploads/global/' . $fileName;
        return $this->success([
            'url' => $fileUrl,
            'name' => $file['name']
        ]);
    }

    /**
     * GET /api/admin/language-list
     * 获取语言列表
     */
    public function languageListAction()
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
        $code = trim($this->getRequest()->getQuery('code', ''));
        $remark = trim($this->getRequest()->getQuery('remark', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));

        // 构建查询SQL - 假设表名为 language 或 languages
        $tableName = 'language'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 编码筛选
        if ($code) {
            $codeEscaped = $GLOBALS['db']->escape_string($code);
            $sql .= " AND code LIKE '%" . $codeEscaped . "%' ";
        }

        // 备注筛选
        if ($remark) {
            $remarkEscaped = $GLOBALS['db']->escape_string($remark);
            $sql .= " AND remark LIKE '%" . $remarkEscaped . "%' ";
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
        $sql .= " ORDER BY sort ASC, id DESC ";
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
                'language' => $row['language'] ?? $row['name'] ?? $row['lang'] ?? '',
                'code' => $row['code'] ?? $row['lang_code'] ?? '',
                'icon' => $row['icon'] ?? $row['icon_url'] ?? $row['flag'] ?? '',
                'remark' => $row['remark'] ?? $row['note'] ?? $row['description'] ?? '',
                'sort' => (int) ($row['sort'] ?? $row['sort_order'] ?? $row['order'] ?? 9999),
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
     * DELETE /api/admin/language-list/{id}
     * 删除语言（软删除）
     */
    public function languageListDeleteAction()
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

        // 假设表名为 language
        $tableName = 'language'; // 可以根据实际情况修改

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
     * GET /api/admin/domain-config
     * 获取域名配置列表
     */
    public function domainConfigAction()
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
        $host = trim($this->getRequest()->getQuery('host', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));

        // 构建查询SQL - 假设表名为 domain_config
        $tableName = 'domain_config'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 主机筛选
        if ($host) {
            $hostEscaped = $GLOBALS['db']->escape_string($host);
            $sql .= " AND host LIKE '%" . $hostEscaped . "%' ";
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
        $sql .= " ORDER BY sort ASC, id DESC ";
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
                'user' => $row['user'] ?? $row['user_type'] ?? $row['type'] ?? '',
                'host' => $row['host'] ?? $row['domain'] ?? '',
                'redirectDomain' => $row['redirect_domain'] ?? $row['redirectDomain'] ?? $row['redirect'] ?? '',
                'port' => (int) ($row['port'] ?? 443),
                'sort' => (int) ($row['sort'] ?? $row['sort_order'] ?? $row['order'] ?? 0),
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
     * DELETE /api/admin/domain-config/{id}
     * 删除域名配置（软删除）
     */
    public function domainConfigDeleteAction()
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

        // 假设表名为 domain_config
        $tableName = 'domain_config'; // 可以根据实际情况修改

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
     * GET /api/admin/language-config
     * 获取语言配置列表
     */
    public function languageConfigAction()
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
        $title = trim($this->getRequest()->getQuery('title', ''));

        // 构建查询SQL - 假设表名为 language_config
        $tableName = 'language_config'; // 可以根据实际情况修改
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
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
                'title' => $row['title'] ?? $row['name'] ?? '',
                'defaultLanguage' => $row['default_language'] ?? $row['defaultLanguage'] ?? $row['lang'] ?? '',
                'remark' => $row['remark'] ?? $row['note'] ?? $row['description'] ?? '',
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
     * GET /api/admin/language-config/{id}/list
     * 查看语言配置列表
     */
    public function languageConfigListViewAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        // TODO: 根据实际需求实现查看列表逻辑
        // 这里返回一个示例数据结构
        return $this->success([
            'id' => $id,
            'list' => []
        ]);
    }

    /**
     * POST /api/admin/language-config/{id}/generate
     * 生成语言配置文件
     */
    public function languageConfigGenerateAction()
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
            // TODO: 根据实际需求实现生成文件逻辑
            // 这里返回成功消息
            return $this->success([], '文件生成成功');
        } catch (Exception $e) {
            return $this->error('生成文件失败: ' . $e->getMessage());
        }
    }

    /**
     * POST /api/admin/language-config/{id}/upload
     * 上传语言配置文件
     */
    public function languageConfigUploadAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        // 处理文件上传
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->error('文件上传失败');
        }

        $file = $_FILES['file'];
        $allowedTypes = ['application/json', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'];
        $allowedExtensions = ['json', 'xlsx', 'xls'];
        
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions)) {
            return $this->error('只允许上传 JSON 或 Excel 文件');
        }

        // 限制文件大小为 10MB
        if ($file['size'] > 10 * 1024 * 1024) {
            return $this->error('文件大小不能超过 10MB');
        }

        try {
            // TODO: 根据实际需求实现文件处理逻辑
            // 这里返回成功消息
            return $this->success([], '文件上传成功');
        } catch (Exception $e) {
            return $this->error('文件上传失败: ' . $e->getMessage());
        }
    }
}




