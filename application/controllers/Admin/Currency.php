<?php

class CurrencyController extends BaseApiController
{
    /**
     * GET /api/currency/market
     * 获取币种市场列表
     */ 
    public function marketAction()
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
        $productType = trim($this->getRequest()->getQuery('productType', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $coinFake = trim($this->getRequest()->getQuery('coinFake', ''));

        // 构建查询SQL
        $sql = "SELECT * FROM coins WHERE 1=1 ";

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 交易符号筛选
        if ($symbol) {
            $symbolEscaped = $GLOBALS['db']->escape_string($symbol);
            $sql .= " AND symbol LIKE '%" . $symbolEscaped . "%' ";
        }

        // 产品类型筛选
        if ($productType) {
            $productTypeEscaped = $GLOBALS['db']->escape_string($productType);
            $sql .= " AND product_type = '" . $productTypeEscaped . "' ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND status = " . $status . " ";
        }

        // 自发币筛选
        if ($coinFake !== '') {
            $coinFake = intval($coinFake);
            $sql .= " AND coin_fake = " . $coinFake . " ";
        }

        // 获取总数
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY `order` ASC, coin_id DESC ";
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
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'productType' => $row['product_type'] ?? '',
                'coinName' => $row['coin_name'] ?? '',
                'symbol' => $row['symbol'] ?? null,
                'tradingPair' => $row['trading_pair'] ?? null,
                'tradingTime' => $row['trading_time'] ?? null,
                'qtyDecimals' => (int) ($row['qty_decimals'] ?? 0),
                'priceDecimals' => (int) ($row['price_decimals'] ?? 0),
                'fullName' => $row['full_name'] ?? '',
                'withdrawalFee' => $row['withdrawal_fee'] ?? '0',
                'withdrawalMin' => $row['withdrawal_min'] ?? '0',
                'withdrawalMax' => $row['withdrawal_max'] ?? '0',
                'coinContent' => $row['coin_content'] ?? null,
                'coinIcon' => $row['coin_icon'] ?? null,
                'status' => (int) ($row['status'] ?? 1),
                'officialWebsiteLink' => $row['official_website_link'] ?? null,
                'whitePaperLink' => $row['white_paper_link'] ?? null,
                'blockQueryLink' => $row['block_query_link'] ?? null,
                'publishTime' => $row['publish_time'] ?? null,
                'totalIssuance' => $row['total_issuance'] ? (int) $row['total_issuance'] : null,
                'totalCirculation' => $row['total_circulation'] ? (int) $row['total_circulation'] : null,
                'crowdfundingPrice' => $row['crowdfunding_price'] ?? null,
                'order' => (int) ($row['order'] ?? 1),
                'createTime' => $row['created_at'] ?? null,
                'updateTime' => $row['updated_at'] ?? null,
                'isGenWallet' => (int) ($row['is_gen_wallet'] ?? 0),
                'coinFake' => (int) ($row['coin_fake'] ?? 0)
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
     * GET /api/currency/contract-config
     * 获取永续合约配置列表
     */
    public function contractConfigAction()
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
        $coinId = trim($this->getRequest()->getQuery('coinId', ''));
        $coinName = trim($this->getRequest()->getQuery('coinName', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));
        $tradeStatus = trim($this->getRequest()->getQuery('tradeStatus', ''));

        // 构建查询SQL - 假设表名为 contract_config，如果不同请修改
        // 如果表结构不同，需要根据实际表结构调整字段名
        $sql = "SELECT c.*, co.coin_name 
                FROM contract_config c 
                LEFT JOIN coins co ON c.coin_id = co.coin_id 
                WHERE 1=1 ";

        // 币种ID筛选
        if ($coinId) {
            if (is_numeric($coinId)) {
                $sql .= " AND c.coin_id = " . intval($coinId) . " ";
            }
        }

        // 币种名称筛选
        if ($coinName) {
            $coinNameEscaped = $GLOBALS['db']->escape_string($coinName);
            $sql .= " AND co.coin_name LIKE '%" . $coinNameEscaped . "%' ";
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND c.status = " . $status . " ";
        }

        // 交易状态筛选
        if ($tradeStatus !== '') {
            $tradeStatus = intval($tradeStatus);
            $sql .= " AND c.trade_status = " . $tradeStatus . " ";
        }

        // 获取总数
        $countSql = str_replace('SELECT c.*, co.coin_name', 'SELECT COUNT(*) as total', $sql);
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

        // 格式化返回数据
        // 注意：字段名需要根据实际数据库表结构调整
        $records = [];
        foreach ($list as $row) {
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'coinId' => (int) ($row['coin_id'] ?? 0),
                'coinName' => $row['coin_name'] ?? '',
                'makerFeeRate' => $row['maker_fee_rate'] ?? $row['makerFeeRate'] ?? '0',
                'takerFeeRate' => $row['taker_fee_rate'] ?? $row['takerFeeRate'] ?? '0',
                'leverageMultiple' => $row['leverage_multiple'] ?? $row['leverageMultiple'] ?? '0',
                'defaultLeverage' => $row['default_leverage'] ?? $row['defaultLeverage'] ?? '0',
                'settlementSlippage' => $row['settlement_slippage'] ?? $row['settlementSlippage'] ?? '0',
                'status' => (int) ($row['status'] ?? 1),
                'tradeStatus' => (int) ($row['trade_status'] ?? $row['tradeStatus'] ?? 1),
                'createTime' => $row['created_at'] ?? $row['createTime'] ?? null,
                'updateTime' => $row['updated_at'] ?? $row['updateTime'] ?? null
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
     * GET /api/currency/option-config
     * 获取期权秒合约配置列表
     */
    public function optionConfigAction()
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
        $id = trim($this->getRequest()->getQuery('id', ''));
        $seconds = trim($this->getRequest()->getQuery('seconds', ''));
        $status = trim($this->getRequest()->getQuery('status', ''));

        // 构建查询SQL - 假设表名为 option_config，如果不同请修改
        $sql = "SELECT * FROM option_config WHERE 1=1 ";

        // ID筛选
        if ($id) {
            if (is_numeric($id)) {
                $sql .= " AND id = " . intval($id) . " ";
            }
        }

        // 秒数筛选
        if ($seconds) {
            if (is_numeric($seconds)) {
                $sql .= " AND seconds = " . intval($seconds) . " ";
            }
        }

        // 状态筛选
        if ($status !== '') {
            $status = intval($status);
            $sql .= " AND status = " . $status . " ";
        }

        // 获取总数
        $countSql = str_replace('SELECT *', 'SELECT COUNT(*) as total', $sql);
        $totalRow = $GLOBALS['db']->getRow($countSql);
        $total = (int) ($totalRow['total'] ?? 0);

        // 排序和分页
        $sql .= " ORDER BY seconds ASC, id DESC ";
        $sql .= " LIMIT " . intval($start) . ", " . intval($size);

        // 获取列表数据
        $list = $GLOBALS['db']->getAll($sql);
        if (!is_array($list)) {
            $list = [];
        }

        // 格式化返回数据
        // 注意：字段名需要根据实际数据库表结构调整
        $records = [];
        foreach ($list as $row) {
            $records[] = [
                'id' => (int) ($row['id'] ?? 0),
                'seconds' => (int) ($row['seconds'] ?? 0),
                'targetYield' => $row['target_yield'] ?? $row['targetYield'] ?? '0',
                'feeRate' => $row['fee_rate'] ?? $row['feeRate'] ?? '0',
                'minInvestment' => $row['min_investment'] ?? $row['minInvestment'] ?? '0',
                'maxLimit' => $row['max_limit'] ?? $row['maxLimit'] ?? '0',
                'status' => (int) ($row['status'] ?? 1),
                'createTime' => $row['created_at'] ?? $row['createTime'] ?? null,
                'updateTime' => $row['updated_at'] ?? $row['updateTime'] ?? null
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
     * GET /api/currency/market/:id
     * 获取币种详情
     */
    public function marketDetailAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $coinId = (int) $this->getRequest()->getParam('id', 0);
        if (!$coinId) {
            return $this->error('币种ID不能为空');
        }

        $sql = "SELECT * FROM coins WHERE coin_id = " . intval($coinId) . " LIMIT 1";
        $row = $GLOBALS['db']->getRow($sql);
        
        if (!$row) {
            return $this->error('币种不存在', 404);
        }

        // 格式化返回数据
        $data = [
            'coinId' => (int) ($row['coin_id'] ?? 0),
            'productType' => $row['product_type'] ?? '',
            'coinName' => $row['coin_name'] ?? '',
            'symbol' => $row['symbol'] ?? null,
            'tradingPair' => $row['trading_pair'] ?? null,
            'tradingTime' => $row['trading_time'] ?? null,
            'qtyDecimals' => (int) ($row['qty_decimals'] ?? 0),
            'priceDecimals' => (int) ($row['price_decimals'] ?? 0),
            'fullName' => $row['full_name'] ?? '',
            'withdrawalFee' => $row['withdrawal_fee'] ?? '0',
            'withdrawalMin' => $row['withdrawal_min'] ?? '0',
            'withdrawalMax' => $row['withdrawal_max'] ?? '0',
            'coinContent' => $row['coin_content'] ?? null,
            'coinIcon' => $row['coin_icon'] ?? null,
            'status' => (int) ($row['status'] ?? 1),
            'officialWebsiteLink' => $row['official_website_link'] ?? null,
            'whitePaperLink' => $row['white_paper_link'] ?? null,
            'blockQueryLink' => $row['block_query_link'] ?? null,
            'publishTime' => $row['publish_time'] ?? null,
            'totalIssuance' => $row['total_issuance'] ? (int) $row['total_issuance'] : null,
            'totalCirculation' => $row['total_circulation'] ? (int) $row['total_circulation'] : null,
            'crowdfundingPrice' => $row['crowdfunding_price'] ?? null,
            'order' => (int) ($row['order'] ?? 1),
            'isGenWallet' => (int) ($row['is_gen_wallet'] ?? 0),
            'coinFake' => (int) ($row['coin_fake'] ?? 0)
        ];

        return $this->success($data);
    }

    /**
     * PUT /api/currency/market/:id
     * 更新币种信息
     */
    public function marketUpdateAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $coinId = (int) $this->getRequest()->getParam('id', 0);
        if (!$coinId) {
            return $this->error('币种ID不能为空');
        }

        // 获取请求数据
        $data = [];
        
        // 基础信息
        if ($this->getJsonParam('coinName') !== null) {
            $data['coin_name'] = trim($this->getJsonParam('coinName', ''));
        }
        if ($this->getJsonParam('symbol') !== null) {
            $data['symbol'] = trim($this->getJsonParam('symbol', ''));
        }
        if ($this->getJsonParam('productType') !== null) {
            $data['product_type'] = trim($this->getJsonParam('productType', ''));
        }
        if ($this->getJsonParam('fullName') !== null) {
            $data['full_name'] = trim($this->getJsonParam('fullName', ''));
        }
        if ($this->getJsonParam('tradingPair') !== null) {
            $data['trading_pair'] = trim($this->getJsonParam('tradingPair', ''));
        }
        
        // 精度
        if ($this->getJsonParam('qtyDecimals') !== null) {
            $data['qty_decimals'] = (int) $this->getJsonParam('qtyDecimals', 0);
        }
        if ($this->getJsonParam('priceDecimals') !== null) {
            $data['price_decimals'] = (int) $this->getJsonParam('priceDecimals', 0);
        }
        
        // 提币相关
        if ($this->getJsonParam('withdrawalFee') !== null) {
            $data['withdrawal_fee'] = trim($this->getJsonParam('withdrawalFee', '0'));
        }
        if ($this->getJsonParam('withdrawalMin') !== null) {
            $data['withdrawal_min'] = trim($this->getJsonParam('withdrawalMin', '0'));
        }
        if ($this->getJsonParam('withdrawalMax') !== null) {
            $data['withdrawal_max'] = trim($this->getJsonParam('withdrawalMax', '0'));
        }
        
        // 状态和排序
        if ($this->getJsonParam('status') !== null) {
            $data['status'] = (int) $this->getJsonParam('status', 1);
        }
        if ($this->getJsonParam('order') !== null) {
            $data['order'] = (int) $this->getJsonParam('order', 1);
        }
        if ($this->getJsonParam('coinFake') !== null) {
            $data['coin_fake'] = (int) $this->getJsonParam('coinFake', 0);
        }
        
        // 其他可选字段
        if ($this->getJsonParam('coinIcon') !== null) {
            $data['coin_icon'] = trim($this->getJsonParam('coinIcon', ''));
        }
        if ($this->getJsonParam('coinContent') !== null) {
            $data['coin_content'] = trim($this->getJsonParam('coinContent', ''));
        }
        if ($this->getJsonParam('officialWebsiteLink') !== null) {
            $data['official_website_link'] = trim($this->getJsonParam('officialWebsiteLink', ''));
        }
        if ($this->getJsonParam('whitePaperLink') !== null) {
            $data['white_paper_link'] = trim($this->getJsonParam('whitePaperLink', ''));
        }
        if ($this->getJsonParam('blockQueryLink') !== null) {
            $data['block_query_link'] = trim($this->getJsonParam('blockQueryLink', ''));
        }

        if (empty($data)) {
            return $this->error('没有要更新的数据');
        }

        // 更新数据
        $updateFields = [];
        foreach ($data as $key => $value) {
            $escapedValue = $GLOBALS['db']->escape_string($value);
            $updateFields[] = "`$key` = '$escapedValue'";
        }
        
        $updateFields[] = "`updated_at` = NOW()";
        
        $sql = "UPDATE coins SET " . implode(', ', $updateFields) . " WHERE coin_id = " . intval($coinId) . " LIMIT 1";
        
        if (!$GLOBALS['db']->query($sql)) {
            return $this->error('更新失败：' . $GLOBALS['db']->error());
        }

        return $this->success(null, '更新成功');
    }
}

