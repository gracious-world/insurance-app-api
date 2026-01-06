<?php

class OperationController extends BaseApiController
{
    /**
     * GET /api/operation/recharge-config
     * 获取充值配置
     */
    public function rechargeConfigAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false; 
        }

        // 从数据库获取配置，假设表名为 recharge_config
        // 如果表结构不同，请根据实际情况调整
        $sql = "SELECT * FROM recharge_config ORDER BY type ASC";
        $list = $GLOBALS['db']->getAll($sql);
        
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $result = [
            'trc' => null,
            'eth' => null,
            'btc' => null,
            'bankCard' => null,
            'thirdParty' => null
        ];

        foreach ($list as $row) {
            $type = $row['type'] ?? '';
            $typeMap = [
                'trc' => 'trc',
                'eth' => 'eth',
                'btc' => 'btc',
                'bank_card' => 'bankCard',
                'third_party' => 'thirdParty'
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
     * POST /api/operation/recharge-config/save
     * 保存充值配置
     */
    public function rechargeConfigSaveAction()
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
            'trc' => $data['trc'] ?? null,
            'eth' => $data['eth'] ?? null,
            'btc' => $data['btc'] ?? null,
            'bankCard' => $data['bankCard'] ?? null,
            'thirdParty' => $data['thirdParty'] ?? null
        ];

        $typeMap = [
            'trc' => 'trc',
            'eth' => 'eth',
            'btc' => 'btc',
            'bankCard' => 'bank_card',
            'thirdParty' => 'third_party'
        ];

        try {
            foreach ($configs as $key => $config) {
                if (!$config) continue;

                $type = $typeMap[$key] ?? $key;
                $address = $GLOBALS['db']->escape_string($config['address'] ?? '');
                $image = $GLOBALS['db']->escape_string($config['image'] ?? '');
                $imageName = $GLOBALS['db']->escape_string($config['imageName'] ?? '');
                $isShow = isset($config['isShow']) ? intval($config['isShow']) : 1;

                // 检查是否存在
                $checkSql = "SELECT id FROM recharge_config WHERE type = '" . $GLOBALS['db']->escape_string($type) . "'";
                $exists = $GLOBALS['db']->getRow($checkSql);

                if ($exists) {
                    // 更新
                    $updateSql = "UPDATE recharge_config SET 
                        address = '" . $address . "',
                        image = '" . $image . "',
                        image_name = '" . $imageName . "',
                        is_show = " . $isShow . ",
                        updated_at = NOW()
                        WHERE type = '" . $GLOBALS['db']->escape_string($type) . "'";
                    $GLOBALS['db']->query($updateSql);
                } else {
                    // 插入
                    $insertSql = "INSERT INTO recharge_config (type, address, image, image_name, is_show, created_at, updated_at) 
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
     * POST /api/operation/recharge-config/upload
     * 上传图片
     */
    public function rechargeConfigUploadAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取上传的文件
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->error('文件上传失败');
        }

        $file = $_FILES['file'];
        $type = $_POST['type'] ?? '';

        // 验证文件类型
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $file['type'];
        if (!in_array($fileType, $allowedTypes)) {
            return $this->error('只支持 JPG、PNG、GIF、WEBP 格式的图片');
        }

        // 验证文件大小（5MB）
        if ($file['size'] > 5 * 1024 * 1024) {
            return $this->error('图片大小不能超过 5MB');
        }

        // 生成文件名
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = 'recharge_' . $type . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;

        // 上传目录（根据实际情况调整路径）
        $uploadDir = APP_PATH . '/../public/uploads/recharge/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = $uploadDir . $fileName;

        // 移动文件
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return $this->error('文件保存失败');
        }

        // 返回文件URL（根据实际情况调整URL路径）
        $fileUrl = '/uploads/recharge/' . $fileName;

            return $this->success([
            'url' => $fileUrl,
            'name' => $file['name']
        ]);
    }

    /**
     * GET /api/operation/withdraw-config
     * 获取提款配置
     */
    public function withdrawConfigAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 从数据库获取配置，假设表名为 withdraw_config
        // 如果表结构不同，请根据实际情况调整
        $sql = "SELECT * FROM withdraw_config ORDER BY type ASC";
        $list = $GLOBALS['db']->getAll($sql);
        
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        $result = [
            'trc' => null,
            'eth' => null,
            'btc' => null,
            'bankCard' => null,
            'thirdParty' => null
        ];

        foreach ($list as $row) {
            $type = $row['type'] ?? '';
            $typeMap = [
                'trc' => 'trc',
                'eth' => 'eth',
                'btc' => 'btc',
                'bank_card' => 'bankCard',
                'third_party' => 'thirdParty'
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
     * POST /api/operation/withdraw-config/save
     * 保存提款配置
     */
    public function withdrawConfigSaveAction()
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
            'trc' => $data['trc'] ?? null,
            'eth' => $data['eth'] ?? null,
            'btc' => $data['btc'] ?? null,
            'bankCard' => $data['bankCard'] ?? null,
            'thirdParty' => $data['thirdParty'] ?? null
        ];

        $typeMap = [
            'trc' => 'trc',
            'eth' => 'eth',
            'btc' => 'btc',
            'bankCard' => 'bank_card',
            'thirdParty' => 'third_party'
        ];

        try {
            foreach ($configs as $key => $config) {
                if (!$config) continue;

                $type = $typeMap[$key] ?? $key;
                $address = $GLOBALS['db']->escape_string($config['address'] ?? '');
                $image = $GLOBALS['db']->escape_string($config['image'] ?? '');
                $imageName = $GLOBALS['db']->escape_string($config['imageName'] ?? '');
                $isShow = isset($config['isShow']) ? intval($config['isShow']) : 1;

                // 检查是否存在
                $checkSql = "SELECT id FROM withdraw_config WHERE type = '" . $GLOBALS['db']->escape_string($type) . "'";
                $exists = $GLOBALS['db']->getRow($checkSql);

                if ($exists) {
                    // 更新
                    $updateSql = "UPDATE withdraw_config SET 
                        address = '" . $address . "',
                        image = '" . $image . "',
                        image_name = '" . $imageName . "',
                        is_show = " . $isShow . ",
                        updated_at = NOW()
                        WHERE type = '" . $GLOBALS['db']->escape_string($type) . "'";
                    $GLOBALS['db']->query($updateSql);
                } else {
                    // 插入
                    $insertSql = "INSERT INTO withdraw_config (type, address, image, image_name, is_show, created_at, updated_at) 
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
     * POST /api/operation/withdraw-config/upload
     * 上传图片
     */
    public function withdrawConfigUploadAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取上传的文件
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->error('文件上传失败');
        }

        $file = $_FILES['file'];
        $type = $_POST['type'] ?? '';

        // 验证文件类型
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $file['type'];
        if (!in_array($fileType, $allowedTypes)) {
            return $this->error('只支持 JPG、PNG、GIF、WEBP 格式的图片');
        }

        // 验证文件大小（5MB）
        if ($file['size'] > 5 * 1024 * 1024) {
            return $this->error('图片大小不能超过 5MB');
        }

        // 生成文件名
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = 'withdraw_' . $type . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;

        // 上传目录（根据实际情况调整路径）
        $uploadDir = APP_PATH . '/../public/uploads/withdraw/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = $uploadDir . $fileName;

        // 移动文件
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return $this->error('文件保存失败');
        }

        // 返回文件URL（根据实际情况调整URL路径）
        $fileUrl = '/uploads/withdraw/' . $fileName;

            return $this->success([
            'url' => $fileUrl,
            'name' => $file['name']
        ]);
    }

    /**
     * GET /api/operation/pledge-finance-config
     * 获取质押理财配置列表
     */
    public function pledgeFinanceConfigAction()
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
        $name = trim($this->getRequest()->getQuery('name', ''));
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));

        // 构建查询SQL
        $sql = "SELECT * FROM pledge_product WHERE deleted_at IS NULL ";

        // 项目名称筛选
        if ($name) {
            $nameEscaped = $GLOBALS['db']->escape_string($name);
            $sql .= " AND name LIKE '%" . $nameEscaped . "%' ";
        }

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND coin_name LIKE '%" . $coinNameEscaped . "%' ";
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
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $row['name'] ?? '',
                'content' => $row['content'] ?? '',
                'cover' => $row['cover'] ?? '',
                'spreadImg' => $row['spread_img'] ?? '',
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'coinName' => $row['coin_name'] ?? '',
                'cycle' => (int) ($row['cycle'] ?? 0),
                'rate' => (int) ($row['rate'] ?? 0),
                'status' => (int) ($row['status'] ?? 1),
                'minAmount' => (int) ($row['min_amount'] ?? 1),
                'maxAmount' => (int) ($row['max_amount'] ?? 999999999),
                'canBuyNum' => (int) ($row['can_buy_num'] ?? 1),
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
     * POST /api/operation/pledge-finance-config
     * 创建质押理财配置
     */
    public function pledgeFinanceConfigCreateAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $data = $this->jsonBody;
        if (!$data || !is_array($data)) {
            return $this->error('参数错误');
        }

        $name = $GLOBALS['db']->escape_string($data['name'] ?? '');
        $content = $GLOBALS['db']->escape_string($data['content'] ?? '');
        $cover = $GLOBALS['db']->escape_string($data['cover'] ?? '');
        $spreadImg = $GLOBALS['db']->escape_string($data['spreadImg'] ?? '');
        $coinId = isset($data['coinId']) ? intval($data['coinId']) : 0;
        $coinName = $GLOBALS['db']->escape_string($data['coinName'] ?? '');
        $cycle = isset($data['cycle']) ? intval($data['cycle']) : 0;
        $rate = isset($data['rate']) ? intval($data['rate']) : 0;
        $status = isset($data['status']) ? intval($data['status']) : 1;
        $minAmount = isset($data['minAmount']) ? intval($data['minAmount']) : 1;
        $maxAmount = isset($data['maxAmount']) ? intval($data['maxAmount']) : 999999999;
        $canBuyNum = isset($data['canBuyNum']) ? intval($data['canBuyNum']) : 1;

        try {
            $insertSql = "INSERT INTO pledge_product 
                (name, content, cover, spread_img, coin_id, coin_name, cycle, rate, status, min_amount, max_amount, can_buy_num, created_at, updated_at) 
                VALUES (
                    '" . $name . "',
                    '" . $content . "',
                    '" . $cover . "',
                    '" . $spreadImg . "',
                    " . $coinId . ",
                    '" . $coinName . "',
                    " . $cycle . ",
                    " . $rate . ",
                    " . $status . ",
                    " . $minAmount . ",
                    " . $maxAmount . ",
                    " . $canBuyNum . ",
                    NOW(),
                    NOW()
                )";
            $GLOBALS['db']->query($insertSql);
            $insertId = $GLOBALS['db']->insertId();

            return $this->success(['id' => $insertId], '创建成功');
        } catch (Exception $e) {
            return $this->error('创建失败: ' . $e->getMessage());
        }
    }

    /**
     * PUT /api/operation/pledge-finance-config/{id}
     * 更新质押理财配置
     */
    public function pledgeFinanceConfigUpdateAction()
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

        $data = $this->jsonBody;
        if (!$data || !is_array($data)) {
            return $this->error('参数错误');
        }

        $name = $GLOBALS['db']->escape_string($data['name'] ?? '');
        $content = $GLOBALS['db']->escape_string($data['content'] ?? '');
        $cover = $GLOBALS['db']->escape_string($data['cover'] ?? '');
        $spreadImg = $GLOBALS['db']->escape_string($data['spreadImg'] ?? '');
        $coinId = isset($data['coinId']) ? intval($data['coinId']) : 0;
        $coinName = $GLOBALS['db']->escape_string($data['coinName'] ?? '');
        $cycle = isset($data['cycle']) ? intval($data['cycle']) : 0;
        $rate = isset($data['rate']) ? intval($data['rate']) : 0;
        $status = isset($data['status']) ? intval($data['status']) : 1;
        $minAmount = isset($data['minAmount']) ? intval($data['minAmount']) : 1;
        $maxAmount = isset($data['maxAmount']) ? intval($data['maxAmount']) : 999999999;
        $canBuyNum = isset($data['canBuyNum']) ? intval($data['canBuyNum']) : 1;

        try {
            $updateSql = "UPDATE pledge_product SET 
                name = '" . $name . "',
                content = '" . $content . "',
                cover = '" . $cover . "',
                spread_img = '" . $spreadImg . "',
                coin_id = " . $coinId . ",
                coin_name = '" . $coinName . "',
                cycle = " . $cycle . ",
                rate = " . $rate . ",
                status = " . $status . ",
                min_amount = " . $minAmount . ",
                max_amount = " . $maxAmount . ",
                can_buy_num = " . $canBuyNum . ",
                updated_at = NOW()
                WHERE id = " . $id;
            $GLOBALS['db']->query($updateSql);

            return $this->success([], '更新成功');
        } catch (Exception $e) {
            return $this->error('更新失败: ' . $e->getMessage());
        }
    }

    /**
     * DELETE /api/operation/pledge-finance-config/{id}
     * 删除质押理财配置（软删除）
     */
    public function pledgeFinanceConfigDeleteAction()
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

        try {
            $deleteSql = "UPDATE pledge_product SET deleted_at = NOW() WHERE id = " . $id;
            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * POST /api/operation/pledge-finance-config/upload
     * 上传图片
     */
    public function pledgeFinanceConfigUploadAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        // 获取上传的文件
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return $this->error('文件上传失败');
        }

        $file = $_FILES['file'];
        $type = $_POST['type'] ?? 'cover';

        // 验证文件类型
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $file['type'];
        if (!in_array($fileType, $allowedTypes)) {
            return $this->error('只支持 JPG、PNG、GIF、WEBP 格式的图片');
        }

        // 验证文件大小（5MB）
        if ($file['size'] > 5 * 1024 * 1024) {
            return $this->error('图片大小不能超过 5MB');
        }

        // 生成文件名
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = 'pledge_' . $type . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;

        // 上传目录（根据实际情况调整路径）
        $uploadDir = APP_PATH . '/../public/uploads/pledge/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = $uploadDir . $fileName;

        // 移动文件
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return $this->error('文件保存失败');
        }

        // 返回文件URL（根据实际情况调整URL路径）
        $fileUrl = '/uploads/pledge/' . $fileName;

            return $this->success([
            'url' => $fileUrl,
            'name' => $file['name']
        ]);
    }

    /**
     * GET /api/operation/loan-config
     * 获取借款配置列表
     */
    public function loanConfigAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL
        $sql = "SELECT l.*, u.account, u.username 
                FROM loan l 
                LEFT JOIN users u ON l.user_id = u.user_id 
                WHERE l.deleted_at IS NULL ";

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
            
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'userId' => (int) ($row['user_id'] ?? 0),
                'username' => $username,
                'amount' => (int) ($row['amount'] ?? 0),
                'loanRate' => (string) ($row['loan_rate'] ?? '0.00'),
                'jinterest' => (string) ($row['jinterest'] ?? '0.00'),
                'status' => (int) ($row['status'] ?? 0),
                'dayNum' => (int) ($row['day_num'] ?? 0),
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

