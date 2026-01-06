<?php

class ArticleController extends BaseApiController
{
    /**
     * GET /api/articles/news-list
     * 获取新闻列表 
     */
    public function newsListAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 news 或 article
        // 如果表名不同，请修改这里的表名
        $tableName = 'news'; // 可以根据实际情况修改为 article 或其他表名
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
        }

        // 状态筛选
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
                'title' => $row['title'] ?? '',
                'content' => $row['content'] ?? $row['body'] ?? $row['description'] ?? '',
                'readCount' => (int) ($row['read_count'] ?? $row['readCount'] ?? $row['views'] ?? $row['view_count'] ?? 0),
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
     * DELETE /api/articles/news-list/{id}
     * 删除新闻（软删除）
     */
    public function newsListDeleteAction()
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

        // 假设表名为 news
        $tableName = 'news'; // 可以根据实际情况修改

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
     * GET /api/articles/help-center
     * 获取帮助中心列表
     */
    public function helpCenterAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 help_center
        $tableName = 'help_center';
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
        }

        // 状态筛选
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
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => $row['title'] ?? '',
                'content' => $row['content'] ?? $row['body'] ?? $row['description'] ?? '',
                'readCount' => (int) ($row['read_count'] ?? $row['readCount'] ?? $row['views'] ?? $row['view_count'] ?? 0),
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
     * DELETE /api/articles/help-center/{id}
     * 删除帮助中心（软删除）
     */
    public function helpCenterDeleteAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        $tableName = 'help_center';

        try {
            $checkSql = "SHOW COLUMNS FROM {$tableName} LIKE 'deleted_at'";
            $hasDeletedAt = $GLOBALS['db']->getRow($checkSql);

            if ($hasDeletedAt) {
                $deleteSql = "UPDATE {$tableName} SET deleted_at = NOW() WHERE id = " . $id;
            } else {
                $deleteSql = "DELETE FROM {$tableName} WHERE id = " . $id;
            }

            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * GET /api/articles/notice-list
     * 获取公告列表
     */
    public function noticeListAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 notice
        $tableName = 'notice';
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
        }

        // 状态筛选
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
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => $row['title'] ?? '',
                'content' => $row['content'] ?? $row['body'] ?? $row['description'] ?? '',
                'readCount' => (int) ($row['read_count'] ?? $row['readCount'] ?? $row['views'] ?? $row['view_count'] ?? 0),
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
     * DELETE /api/articles/notice-list/{id}
     * 删除公告（软删除）
     */
    public function noticeListDeleteAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        $tableName = 'notice';

        try {
            $checkSql = "SHOW COLUMNS FROM {$tableName} LIKE 'deleted_at'";
            $hasDeletedAt = $GLOBALS['db']->getRow($checkSql);

            if ($hasDeletedAt) {
                $deleteSql = "UPDATE {$tableName} SET deleted_at = NOW() WHERE id = " . $id;
            } else {
                $deleteSql = "DELETE FROM {$tableName} WHERE id = " . $id;
            }

            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * GET /api/articles/single-page
     * 获取单页管理列表
     */
    public function singlePageAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 single_page
        $tableName = 'single_page';
        $sql = "SELECT * FROM {$tableName} WHERE deleted_at IS NULL ";

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
        }

        // 状态筛选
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
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => $row['title'] ?? '',
                'content' => $row['content'] ?? $row['body'] ?? $row['description'] ?? '',
                'readCount' => (int) ($row['read_count'] ?? $row['readCount'] ?? $row['views'] ?? $row['view_count'] ?? 0),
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
     * DELETE /api/articles/single-page/{id}
     * 删除单页（软删除）
     */
    public function singlePageDeleteAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $id = (int) $this->getRequest()->getParam('id', 0);
        if (!$id) {
            return $this->error('ID不能为空');
        }

        $tableName = 'single_page';

        try {
            $checkSql = "SHOW COLUMNS FROM {$tableName} LIKE 'deleted_at'";
            $hasDeletedAt = $GLOBALS['db']->getRow($checkSql);

            if ($hasDeletedAt) {
                $deleteSql = "UPDATE {$tableName} SET deleted_at = NOW() WHERE id = " . $id;
            } else {
                $deleteSql = "DELETE FROM {$tableName} WHERE id = " . $id;
            }

            $GLOBALS['db']->query($deleteSql);

            return $this->success([], '删除成功');
        } catch (Exception $e) {
            return $this->error('删除失败: ' . $e->getMessage());
        }
    }
}

