<?php

defined('IN_PRJ') or die('No permission resources.');

// 显式导入 user 模型（使用 require_once 确保文件被加载）
if (!class_exists('user', false)) {
    require_once APP_PATH . '/application/models/user.php';
}

// 显式导入 fin 模型（使用 require_once 确保文件被加载）
if (!class_exists('fin', false)) {
    require_once APP_PATH . '/application/models/fin.php';
}

/**
 * 支付相关的 
 */
 
class Api_PayController extends BaseAppController
{

    public function init()
    {
        parent::init();
        // BaseAppController 已经处理了 JSON 响应和 CORS
    }

    /**
     * GET /api/pay/getLists
     * 获取支付列表
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 getlistsAction
     */
    public function getlistsAction() 
    {
        $payLists = $GLOBALS['db']->getAll("SELECT * FROM caipao_paychannel WHERE status != 0 ORDER BY id ASC");

        // 返回用户信息，隐藏敏感字段
        // $userInfo = [
        //     'user_id' => $user['id'],
        //     'username' => $user['username'] ?? '',
        //     'account' => $user['account'] ?? '',
        //     'email' => $user['email'] ?? '',
        //     'phone' => $user['phone'] ?? '',
        //     'balance' => $user['balance'] ?? $user['money'] ?? $user['cny'] ?? 0,
        //     'edc_point' => $user['edc_point'] ?? 0,
        //     'vip_level' => $user['vip_level'] ?? $user['level'] ?? 0,
        //     'status' => $user['status'] ?? 0,
        // ];

        return $this->appSuccess($payLists);
    }


    /** 下单购买 */
    public function buyAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        $user = user::getItemById($userId);
        if (!$user || $user['islock'] == 1) {
            return $this->appError('用户不存在或被禁用', 404);
        }

        $amount = $this->getJsonParam('amount', 0);
        $productId  = $this->getJsonParam('productId', 0);
        $fund_pwd = $this->getJsonParam('fund_pwd', '');

        if ($amount <= 0) {
            return $this->appError('金额不能小于0', 400);
        }

        if (empty($fund_pwd)) {
            return $this->appError('请输入资金密码', 400);
        }
        
        // 验证资金密码
        $userPayPwd = isset($user['tradepassword']) ? $user['tradepassword'] : '';
        if (empty($userPayPwd)) {
            return $this->appError('未设置资金密码，请先设置', 400);
        }
        
        // 验证资金密码（可能是明文或MD5加密）
        if ($userPayPwd != $fund_pwd && $userPayPwd != md5($fund_pwd)) {
            return $this->appError('资金密码错误', 400);
        }
        
        //查找产品表 
        $product = $GLOBALS['db']->getRow("SELECT * FROM products WHERE  id = $productId");
        if (!$product) {
            return $this->appError('产品不存在', 404);
        }
        
        if($user['balance'] < $product['buy_price']) {
            return $this->appError('余额不足', 400);
        }
        //如果有未完成的订单，提示 
        $order = $GLOBALS['db']->getRow("SELECT * FROM orders WHERE user_id = $userId AND( status = 0 OR status = 1)");
        if($order) {
            return $this->appError('有正在进行的保单，请先完结保单', 400);
        }
        
        // 检查每天购买次数限制（每天最多2次）
        $todayStart = date('Y-m-d 00:00:00');
        $todayEnd = date('Y-m-d 23:59:59');
        $todayOrdersSql = "SELECT COUNT(*) as count FROM orders WHERE user_id = $userId AND created_at >= '$todayStart' AND created_at <= '$todayEnd'";
        $todayOrdersResult = $GLOBALS['db']->getRow($todayOrdersSql);
        $todayOrderCount = isset($todayOrdersResult['count']) ? intval($todayOrdersResult['count']) : 0;
        
        // if ($todayOrderCount >= 2) {
        //     return $this->appError('每天仅限购买2次套餐，您今日已购买' . $todayOrderCount . '次', 400);
        // }
        
        // 检查两次购买之间的时间间隔（至少30分钟）
        // if ($todayOrderCount > 0) {
        //     // 获取今天最后一次订单的创建时间
        //     $lastOrderSql = "SELECT created_at FROM orders WHERE user_id = $userId AND created_at >= '$todayStart' AND created_at <= '$todayEnd' ORDER BY created_at DESC LIMIT 1";
        //     $lastOrder = $GLOBALS['db']->getRow($lastOrderSql);
            
        //     if ($lastOrder && isset($lastOrder['created_at'])) {
        //         $lastOrderTime = strtotime($lastOrder['created_at']);
        //         $currentTime = time();
        //         $timeDiff = $currentTime - $lastOrderTime; // 时间差（秒）
        //         $minInterval = 30 * 60; // 30分钟 = 1800秒
                
        //         if ($timeDiff < $minInterval) {
        //             $remainingMinutes = ceil(($minInterval - $timeDiff) / 60);
        //             return $this->appError('两次购买套餐之间需间隔至少30分钟，请等待' . $remainingMinutes . '分钟后再试', 400);
        //         }
        //     }
        // }
        
        if(!fin::buy($user, $product)) {
            return $this->appError('购买失败', 400);
        }
        return $this->appSuccess('购买成功');
    }

    /** 订单列表  */
    public function orderListAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $start_time = $this->getJsonParam('start_time', '');
        $end_time = $this->getJsonParam('end_time', '');
        $page = $this->getJsonParam('page', 1);
        $page_size = $this->getJsonParam('page_size', 10);
        $start = ($page - 1) * $page_size;
        $sql = "SELECT * FROM orders WHERE 1 ";
        $sql2 = " SELECT COUNT(*) as total FROM orders WHERE 1 ";
        $where = " and user_id = $userId ";
        if ($start_time) {
            $where .= " AND created_at >= '$start_time'";
        }
        if ($end_time) {
            $where .= " AND created_at <= '$end_time'";
        }
        $sql .= $where;
        $sql2 .= $where;

        $sql .= " ORDER BY created_at DESC LIMIT $start, $page_size";

        $orders = $GLOBALS['db']->getAll($sql);
        $total = $GLOBALS['db']->getRow($sql2);
        $total = $total['total'];
        $data = [
            'list' => $orders,
            'total' => $total,
            'page' => $page,
            'page_size' => $page_size,
        ];
        return $this->appSuccess($data);
    }

    /** 充值列表 */
    public function rechargeListAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $start_time = $this->getJsonParam('start_time', '');
        $end_time = $this->getJsonParam('end_time', '');
        $page = $this->getJsonParam('page', 1);
        $page_size = $this->getJsonParam('page_size', 10);
        $sql = "SELECT * FROM caipiao_recharge WHERE 1   ";
        $sql2 = " SELECT COUNT(*) as total FROM caipiao_recharge WHERE 1  ";
        $where = " and uid = $userId ";

        $start = ($page - 1) * $page_size;

        if ($start_time) {
            $where .= " AND created_at >= '$start_time'";
        }
        if ($end_time) {
            $where .= " AND created_at <= '$end_time'";
        }
        $sql .= $where." order by created_at desc  limit $start, $page_size";
        $sql2 .= $where;
        $recharge = $GLOBALS['db']->getAll($sql);
        $total = $GLOBALS['db']->getRow($sql2);
        $total = $total['total'];
        $data = [
            'list' => $recharge,
            'total' => $total,
            'page' => $page,        
            'page_size' => $page_size,
        ];
        return $this->appSuccess($data);
    }
    /** 提现记录列表 */
    public function withdrawRecordAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $start_time = $this->getJsonParam('start_time', '');
        $end_time = $this->getJsonParam('end_time', '');
        $page = $this->getJsonParam('page', 1);
        $page_size = $this->getJsonParam('page_size', 10);
        $start = ($page - 1) * $page_size;
        
        $sql = "SELECT * FROM caipiao_withdraw WHERE 1 ";
        $sql2 = "SELECT COUNT(*) as total FROM caipiao_withdraw WHERE 1 ";
        $where = " AND uid = $userId ";
        
        if ($start_time) {
            $where .= " AND created_at >= '$start_time'";
        }
        if ($end_time) {
            $where .= " AND created_at <= '$end_time'";
        }
        
        $sql .= $where;
        $sql2 .= $where;
        
        $sql .= " ORDER BY created_at DESC LIMIT $start, $page_size";
        
        $withdraw = $GLOBALS['db']->getAll($sql);
        $total = $GLOBALS['db']->getRow($sql2);
        $total = $total['total'];
        
        $data = [
            'list' => $withdraw,
            'total' => $total,
            'page' => $page,
            'page_size' => $page_size,
        ];
        
        return $this->appSuccess($data);
    }

    /** 积分兑换 */
    public function exchangeAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        $user = user::getItemById($userId);
        if (!$user || $user['islock'] == 1) {
            return $this->appError('用户不存在或被禁用', 404);
        }

        $pointsQuantity = $this->getJsonParam('pointsQuantity', 0);
        $paymentPassword = $this->getJsonParam('paymentPassword', '');
        $captcha = $this->getJsonParam('captcha', '');
        $captchaToken = $this->getJsonParam('captchaToken', '');

        if ($pointsQuantity <= 0) {
            return $this->appError('兑换积分数量必须大于0', 400);
        }

        if (empty($paymentPassword)) {
            return $this->appError('请输入资金密码', 400);
        }
        
        // 验证资金密码
        $userPayPwd = isset($user['tradepassword']) ? $user['tradepassword'] : '';
        if (empty($userPayPwd)) {
            return $this->appError('未设置资金密码，请先设置', 400);
        }
        
        // 验证资金密码（可能是明文或MD5加密）
        if ($userPayPwd != $paymentPassword && $userPayPwd != md5($paymentPassword)) {
            return $this->appError('资金密码错误', 400);
        }

        // 验证验证码
        if (empty($captcha) || empty($captchaToken)) {
            return $this->appError('请输入验证码', 400);
        }
        
        // 验证验证码（这里需要根据实际的验证码验证逻辑来实现）
        // TODO: 实现验证码验证逻辑
        
        // 检查 EDC 积分是否足够
        $currentEdcPoint = floatval(isset($user['edc_point']) ? $user['edc_point'] : 0);
        if ($currentEdcPoint < $pointsQuantity) {
            return $this->appError('EDC积分不足', 400);
        }
        
        // 调用兑换方法
        if (!fin::exchange($user, $pointsQuantity)) {
            return $this->appError('兑换失败', 400);
        }
        
        return $this->appSuccess('兑换成功');
    }

    //获得账变记录 接口
    public function fundListAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        $start_time = $this->getJsonParam('start_time', '');
        $end_time = $this->getJsonParam('end_time', '');
        $typename = $this->getJsonParam('typename', ''); // 账变类型筛选
        $page = intval($this->getJsonParam('page', 1));
        $page_size = intval($this->getJsonParam('page_size', 10));
        
        // 确保分页参数有效
        if ($page < 1) {
            $page = 1;
        }
        if ($page_size < 1) {
            $page_size = 10;
        }
        if ($page_size > 100) {
            $page_size = 100;
        }
        
        $start = ($page - 1) * $page_size;
        
        // 构建查询SQL
        $sql = "SELECT * FROM caipiao_fuddetail WHERE uid = $userId";
        $sql2 = "SELECT COUNT(*) as total FROM caipiao_fuddetail WHERE uid = $userId";
        
        $where = "";
        
        // 时间范围筛选（oddtime是时间戳）
        if ($start_time && $start_time != '') {
            $start_timestamp = strtotime($start_time);
            $where .= " AND oddtime >= " . intval($start_timestamp);
        }
        if ($end_time && $end_time != '') {
            $end_timestamp = strtotime($end_time);
            $where .= " AND oddtime <= " . intval($end_timestamp);
        }
        
        // 账变类型筛选
        if ($typename && $typename != '') {
            $typenameEscaped = $GLOBALS['db']->escape_string($typename);
            $where .= " AND typename = '" . $typenameEscaped . "'";
        }
        
        $sql .= $where;
        $sql2 .= $where;
        
        // 按时间倒序排列
        $sql .= " ORDER BY oddtime DESC LIMIT " . $start . ", " . $page_size;
        
        // 获取记录列表
        $records = $GLOBALS['db']->getAll($sql);
        if ($records === false || !is_array($records)) {
            $records = [];
        }
        
        // 获取总数
        $totalResult = $GLOBALS['db']->getRow($sql2);
        $total = isset($totalResult['total']) ? intval($totalResult['total']) : 0;
        
        // 格式化返回数据
        $formattedRecords = [];
        foreach ($records as $row) {
            // 将时间戳转换为日期时间格式
            $timeStr = '';
            if (isset($row['oddtime']) && $row['oddtime'] > 0) {
                $timeStr = date('Y-m-d H:i:s', $row['oddtime']);
            }
            
            $formattedRecords[] = [
                'id' => intval($row['id'] ?? 0),
                'trano' => $row['trano'] ?? '',
                'uid' => intval($row['uid'] ?? 0),
                'username' => $row['username'] ?? '',
                'type' => intval($row['type'] ?? 0),
                'typename' => $row['typename'] ?? '',
                'amount' => floatval($row['amount'] ?? 0),
                'amountbefor' => floatval($row['amountbefor'] ?? 0),
                'amountafter' => floatval($row['amountafter'] ?? 0),
                'dama' => floatval($row['dama'] ?? 0),
                'oddtime' => intval($row['oddtime'] ?? 0),
                'time' => $timeStr, // 格式化后的时间
                'remark' => $row['remark'] ?? '',
                'change' => intval($row['change'] ?? 0), // 1收入；2支出；3未账变
                'desc' => $row['desc'] ?? '',
                'remark1' => $row['remark1'] ?? '',
                'remark2' => $row['remark2'] ?? '',
            ];
        }
        
        // 获取所有可用的账变类型（用于下拉选择）
        $typeSql = "SELECT DISTINCT typename FROM caipiao_fuddetail WHERE uid = $userId AND typename IS NOT NULL AND typename != '' ORDER BY typename ASC";
        $typeList = $GLOBALS['db']->getAll($typeSql);
        $typeNames = [];
        if ($typeList && is_array($typeList)) {
            foreach ($typeList as $typeRow) {
                if (!empty($typeRow['typename'])) {
                    $typeNames[] = $typeRow['typename'];
                }
            }
        }
        
        $data = [
            'list' => $formattedRecords,
            'total' => $total,
            'page' => $page,
            'page_size' => $page_size,
            'typeNames' => $typeNames, // 可用的账变类型列表
        ];
        
        return $this->appSuccess($data);
    }

    //手动续保
        //手动受保
    public function manualInsuranceAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        
        // 查询用户有没有未受保的订单（status = 0）
        $order = $GLOBALS['db']->getRow("SELECT * FROM orders WHERE user_id = " . intval($userId) . " AND status = 0 LIMIT 1");
        if (!$order) {
            return $this->appError('没有未受保的订单', 400);
        }
        
        $orderId = intval($order['id']);
        $orderNo = $order['orderno'];
        $username = $order['username'];
        $productId = isset($order['product_id']) ? intval($order['product_id']) : 0;
        
        if ($productId <= 0) {
            return $this->appError('订单产品信息不完整', 400);
        }
        
        // 获取产品信息，获取第5注金额
        $productSql = "SELECT id, product_title, betting5 FROM products WHERE id = " . $productId . " AND status = 1 LIMIT 1";
        $product = $GLOBALS['db']->getRow($productSql);
        
        if (!$product || empty($product['betting5'])) {
            return $this->appError('产品不存在或第5注信息不完整', 400);
        }
        
        // 解析第5注金额（betting5 的第三段）
        $tmp5 = explode('|', $product['betting5']);
        $feeAmount = 0;
        if (isset($tmp5[2]) && is_numeric($tmp5[2])) {
            $feeAmount = floatval($tmp5[2]);
        }
        
        if ($feeAmount <= 0) {
            return $this->appError('第5注金额无效', 400);
        } 
        //如果没有首次确认 就提示 请先确认订单
        $sql = "SELECT * FROM order_change_history where user_id = $userId and type = 'frist'    ";
        $order_change_history = $GLOBALS['db']->getRow($sql); 
        if(!$order_change_history) {
            return $this->appError('本订单未经首次确认，无法手动续保', 400);
        }

        // 两次手动受保时间不能超过30分钟 // and type = 'order'
        $sql = "SELECT * FROM order_change_history where user_id = $userId and (type = 'order' or type = 'finish' or type='winning') and  created_at >= '".date('Y-m-d 00:00:00')."' and created_at <= '".date('Y-m-d 23:59:59')."' order by created_at desc ";
        //$sql = "SELECT * FROM order_change_history where user_id = $userId and  created_at >= '".date('Y-m-d 00:00:00')."' and created_at <= '".date('Y-m-d 23:59:59')."'";
        $order_change_history2 = $GLOBALS['db']->getRow($sql);
        if($order_change_history2) {
            $timeDiff = time() - strtotime($order_change_history2['created_at']);
            if($timeDiff < 30 * 60) {
                return $this->appError('第二次手动受保时间需相隔30分钟', 400);
            }
        }

       
        $sql ="SELECT count(*) as total from order_change_history where user_id = $userId and type = 'order' and  created_at >= '".date('Y-m-d 00:00:00')."' and created_at <= '".date('Y-m-d 23:59:59')."'";
        $order_change_history = $GLOBALS['db']->getRow($sql);
        if($order_change_history['total'] >= 1) {
            return $this->appError('今天已手动续保超过2次，请明天再试', 400);
        }
        
        // 开启事务，保证扣费 + 账变 + 状态变更的一致性
        $GLOBALS['db']->startTransaction();
        try {
            // 锁定用户行
            $lockSql = "SELECT id, username, balance, parentid, proxy FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
            $lockResult = $GLOBALS['db']->query($lockSql);
            if ($lockResult === false) {
                throw new Exception('锁定用户行失败');
            }
            $lockedUser = mysqli_fetch_assoc($lockResult);
            if (!$lockedUser) {
                throw new Exception('用户不存在');
            }
            
            $currentBalance = floatval($lockedUser['balance']);
            
            // 检查余额是否足够
            if ($currentBalance < $feeAmount) {
                // 余额不足，记录到订单变动表，然后提交事务（只保存变动记录，不扣费）
                $historyData = array(
                    'order_id'  => $orderId,
                    'user_id'   => $userId,
                    'username'  => $GLOBALS['db']->escape_string($username),
                    'info'      => '手动续保，金额不够扣除保费，续保失败',
                );
                $GLOBALS['db']->insert('order_change_history', $historyData);
                
                // 提交事务（保存订单变动记录）
                $GLOBALS['db']->commit();
                
                return $this->appError('余额不足，无法完成手动续保', 400);
            }
            
            // 余额足够，进行续保扣费
            // 生成账变单号
            $trano = date('YmdHis') . $userId . rand(10000, 99999);
            
            $amountBefore = $currentBalance;
            $amountAfter  = $currentBalance - $feeAmount;
            
            // 写入账变明细表
            $fuddetailData = array(
                'trano'       => $trano,
                'uid'         => $userId,
                'username'    => $GLOBALS['db']->escape_string($lockedUser['username']),
                'parentid'    => isset($lockedUser['parentid']) ? intval($lockedUser['parentid']) : 0,
                'proxy'       => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                'type'        => 13, // 13 担保服务费扣除
                'typename'    => '担保服务费扣除',
                'amount'      => $feeAmount,
                'amountbefor' => $amountBefore,
                'amountafter' => $amountAfter,
                'dama'        => 0.00,
                'oddtime'     => time(),
                'remark'      => '手动续保扣除保费',
                'change'      => 2, // 2 支出
                'desc'        => '手动续保扣除第5注保费，订单号：' . $orderNo,
                'isnb'        => 0,
                'remark1'     => '手动续保扣除保费',
                'remark2'     => '',
                'is_recharge' => 0,
                'is_dama'     => 0,
                'is_upgrade'  => 0,
                'is_withdraw' => 0,
                'order_id'    => $orderId,
                'product_id'  => $product['id'],
            );
            
            $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
            if (!$fuddetailId) {
                throw new Exception('创建续保账变记录失败');
            }
            
            // 扣除用户余额（再次在 WHERE 条件中校验余额）
            $updateUserSql = "UPDATE caipiao_member SET balance = balance - " . $feeAmount . " WHERE id = " . $userId . " AND balance >= " . $feeAmount;
            $updateUserResult = $GLOBALS['db']->query($updateUserSql);
            if (!$updateUserResult || $GLOBALS['db']->affected_rows() == 0) {
                throw new Exception('更新用户余额失败，可能余额不足');
            }
            
            // 将订单状态更新为 1（进行中）
            $reopenSql = "UPDATE orders SET status = 1,update_time='".date('Y-m-d H:i:s')."'  WHERE id = " . $orderId . " LIMIT 1";
            $reopenResult = $GLOBALS['db']->query($reopenSql);
            if (!$reopenResult) {
                throw new Exception('更新订单状态为进行中失败');
            }
            
            // 记录到订单变动表：手动续保扣除第5注保费
            $historyData2 = array(
                'order_id'  => $orderId,
                'user_id'   => $userId,
                'username'  => $GLOBALS['db']->escape_string($username),
                'info'      => '手动续保扣除第5注保费',
                'type' => 'order'
            );
            $GLOBALS['db']->insert('order_change_history', $historyData2);
            
            // 提交续保事务
            $GLOBALS['db']->commit();
            
            return $this->appSuccess('手动续保成功');
            
        } catch (Exception $e) {
            // 续保过程中出现异常，回滚事务
            $GLOBALS['db']->rollback();
            return $this->appError('手动续保失败：' . $e->getMessage(), 500);
        }
    }
 
}