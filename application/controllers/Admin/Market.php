<?php

class MarketController extends BaseApiController
{
    /**
     * GET /api/market/coin-control
     * 获取币种调控列表 
     */
    public function coinControlAction()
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
        $status = trim($this->getRequest()->getQuery('status', ''));
        $title = trim($this->getRequest()->getQuery('title', ''));

        // 构建查询SQL - 假设表名为 coin_control 或 market_control
        // 如果表名不同，请修改这里的表名
        $tableName = 'coin_control'; // 可以根据实际情况修改为 market_control 或其他表名
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND status = " . $status . " ";
        }

        // 标题筛选
        if ($title) {
            $titleEscaped = $GLOBALS['db']->escape_string($title);
            $sql .= " AND title LIKE '%" . $titleEscaped . "%' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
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
                'icon' => $row['icon'] ?? $row['coin_icon'] ?? $row['image'] ?? null,
                'title' => $row['title'] ?? $row['name'] ?? $row['coin_name'] ?? '',
                'currentPrice' => (string) ($row['current_price'] ?? $row['price'] ?? $row['currentPrice'] ?? '0.00'),
                'floatingSpread' => (string) ($row['floating_spread'] ?? $row['spread'] ?? $row['floatingSpread'] ?? '0.00'),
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
     * GET /api/market/kline-history
     * 获取K线历史列表
     */
    public function klineHistoryAction()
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
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $symbol = trim($this->getRequest()->getQuery('symbol', ''));
        $timeType = trim($this->getRequest()->getQuery('timeType', ''));
        $startDate = trim($this->getRequest()->getQuery('startDate', ''));
        $endDate = trim($this->getRequest()->getQuery('endDate', ''));

        // 构建查询SQL - 假设表名为 kline_history 或 kline_data
        // 如果表名不同，请修改这里的表名
        $tableName = 'kline_history'; // 可以根据实际情况修改为 kline_data 或其他表名
        $sql = "SELECT * FROM {$tableName} WHERE 1=1 ";

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 交易对筛选
        if ($symbol) {
            $symbolEscaped = $GLOBALS['db']->escape_string($symbol);
            $sql .= " AND symbol LIKE '%" . $symbolEscaped . "%' ";
        }

        // 时间类型筛选
        if ($timeType) {
            $timeTypeEscaped = $GLOBALS['db']->escape_string($timeType);
            $sql .= " AND time_type = '" . $timeTypeEscaped . "' ";
        }

        // 时间范围筛选
        if ($startDate) {
            $startDateEscaped = $GLOBALS['db']->escape_string($startDate);
            $sql .= " AND open_time >= '" . $startDateEscaped . "' ";
        }
        if ($endDate) {
            $endDateEscaped = $GLOBALS['db']->escape_string($endDate);
            $sql .= " AND open_time <= '" . $endDateEscaped . "' ";
        }

        // 获取总数
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY coin_name ASC, open_time DESC ";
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
                'coinName' => $row['coin_name'] ?? $row['coinName'] ?? '',
                'symbol' => $row['symbol'] ?? $row['trading_pair'] ?? '',
                'timeType' => $row['time_type'] ?? $row['timeType'] ?? $row['period'] ?? '',
                'openTime' => $row['open_time'] ?? $row['openTime'] ?? $row['timestamp'] ?? '',
                'openPrice' => (string) ($row['open_price'] ?? $row['openPrice'] ?? $row['open'] ?? '0.00'),
                'highPrice' => (string) ($row['high_price'] ?? $row['highPrice'] ?? $row['high'] ?? '0.00'),
                'lowPrice' => (string) ($row['low_price'] ?? $row['lowPrice'] ?? $row['low'] ?? '0.00'),
                'closePrice' => (string) ($row['close_price'] ?? $row['closePrice'] ?? $row['close'] ?? '0.00'),
                'volume' => (string) ($row['volume'] ?? $row['vol'] ?? '0.00'),
                'amount' => (string) ($row['amount'] ?? $row['quote_volume'] ?? '0.00'),
                'createTime' => $row['created_at'] ?? $row['create_time'] ?? ''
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

