<?php

/**
 * 财务操作 
 * 充值，提款，购买
 * 
 */
defined('IN_PRJ') or die('No permission resources.');

class fin
{
    //购买产品 
    //1  下订单，orders 表
    //2，加入 caipiao_fuddetail 账变明细表
    //3，扣除用户余额

    //使用事务，如果购买失败，则回滚
    static public function buy($user, $product)
    {
        // 参数验证
        if (empty($user) || empty($product)) {
            return false;
        }

        $userId = intval($user['id']);
        $username = $GLOBALS['db']->escape_string($user['username']);
        $productId = intval($product['id']);
        $productTitle = $product['product_title'];

        //取得全部保费
        $allPrice = 0;
        $tmp1 = explode('|', $product['betting1']);
        $tmp2 = explode('|', $product['betting2']);
        $tmp3 = explode('|', $product['betting3']);
        $tmp4 = explode('|', $product['betting4']);
        $tmp5 = explode('|', $product['betting5']);
        //$tmp6 = explode('|', $product['betting6']);
        $allPrice = $tmp5[2]; // 又TMD 的 改了，，，保费为第5注的服务费。$tmp1[2] + $tmp2[2] + $tmp3[2] + $tmp4[2] + $tmp5[2]; //+ $tmp6[3];
        

        $buyPrice = isset($product['buy_price']) ? floatval($product['buy_price']) : (isset($product['price']) ? floatval($product['price']) : 0);

        if ($userId <= 0 || $productId <= 0 || $buyPrice <= 0) {
            return false;
        }

        // 开始事务
        $GLOBALS['db']->startTransaction();

        try {
            // 1. 使用 SELECT ... FOR UPDATE 锁定用户行，防止并发问题
            // FOR UPDATE 会在事务期间锁定该行，其他事务必须等待当前事务完成
            // 注意：LIMIT 1 必须在 FOR UPDATE 之前，所以不能使用 getRow() 方法（它会自动在末尾添加 LIMIT 1）
            $lockSql = "SELECT id, username, balance, parentid, proxy FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
            $lockResult = $GLOBALS['db']->query($lockSql);
            if ($lockResult === false) {
                throw new Exception('锁定用户行失败');
            }
            $lockedUser = mysqli_fetch_assoc($lockResult);

            if (!$lockedUser) {
                throw new Exception('用户不存在');
            }

            // 2. 重新获取最新的余额（在锁定的情况下，确保获取的是最新值）
            $currentBalance = floatval($lockedUser['balance']);


            // 3. 再次检查余额是否足够（在锁定的情况下检查，防止并发问题）
            if ($currentBalance < $buyPrice) {
                throw new Exception('余额不足');
            }
            if ($currentBalance < $buyPrice + $allPrice) {
                throw new Exception('账户资金不足扣除保费，请充值');
            }
            // 4. 生成订单号：日期时间 + 用户ID + 随机数
            $orderNo = date('YmdHis') . $userId . rand(1000, 9999);

            // 5. 插入订单表
            $orderData = array(
                'orderno' => $orderNo,
                'user_id' => $userId,
                'username' => $username,
                'product_id' => $productId,
                'product_title' => $productTitle,
                'buy_price' => $buyPrice,
                'status' => 0, // 0未确认
                'created_at' => date('Y-m-d H:i:s')
            );

            $orderId = $GLOBALS['db']->insert('orders', $orderData);
            if (!$orderId) {
                throw new Exception('创建订单失败');
            }

            // 6. 生成账变单号
            $trano = date('YmdHis') . $userId . rand(10000, 99999);
            
            // 控制两条账变时间相隔 1 秒：购买产品在前，担保服务费扣除在后
            $oddtimeBase = time();

            // 7. 计算账变前后余额
            $amountBefore = $currentBalance;
            $amountAfter = $currentBalance - $buyPrice;

            // 8. 插入账变明细表（使用锁定后的用户信息）
            $fuddetailData = array(
                'trano' => 'buy'.$trano,
                'uid' => $userId,
                'username' => $username,
                'parentid' => isset($lockedUser['parentid']) ? intval($lockedUser['parentid']) : 0,
                'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                'type' => 12, // 12 投保产品购买
                'typename' => '投保产品购买',
                'amount' => $buyPrice,
                'amountbefor' => $amountBefore,
                'amountafter' => $amountAfter,
                'dama' => 0.00,
                'oddtime' => $oddtimeBase,
                'remark' => '购买产品：' . $productTitle,
                'change' => 2, // 2支出
                'desc' => '购买产品订单号：' . $orderNo,
                'isnb' => 0,
                'remark1' => '购买产品：' . $productTitle,
                'remark2' => '',
                'is_recharge' => 0,
                'is_dama' => 0,
                'is_upgrade' => 0,
                'is_withdraw' => 0,
                'order_id'    => $orderId,
                'product_id'  => $productId,
            );

            $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
            if (!$fuddetailId) {
                throw new Exception('创建账变记录失败');
            }

            // 9. 扣除用户余额（在 WHERE 条件中再次检查余额，确保原子性）
            // 这样即使在高并发情况下，也能保证余额不会变成负数
            $updateSql = "UPDATE caipiao_member SET balance = balance - " . $buyPrice . " WHERE id = " . $userId . " AND balance >= " . $buyPrice . "  ";
            $updateResult = $GLOBALS['db']->query($updateSql);
            if (!$updateResult) {
                throw new Exception('更新用户余额失败，可能余额不足');
            }

            // 检查是否真的更新了行（affected_rows）
            if ($GLOBALS['db']->affected_rows() == 0) {
                throw new Exception('余额不足或用户不存在');
            }
            // 扣除保费
            // 计算扣除保费时的余额前后值
            $amountBefore2 = $currentBalance - $buyPrice;  // 扣除购买价格后的余额
            $amountAfter2 = $currentBalance - $buyPrice - $allPrice;  // 扣除购买价格和保费后的余额

            $trano = date('YmdHis') . $userId . rand(10000, 99999);
            
            $fuddetailData2 = array(
                'trano' => $trano,
                'uid' => $userId,
                'username' => $username,
                'parentid' => isset($lockedUser['parentid']) ? intval($lockedUser['parentid']) : 0,
                'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                'type' => 13, // 13 担保服务费扣除
                'typename' => '担保服务费扣除',
                'amount' => $allPrice,
                'amountbefor' => $amountBefore2,  // 修复：使用扣除购买价格后的余额
                'amountafter' => $amountAfter2,   // 修复：使用扣除购买价格和保费后的余额
                'dama' => 0.00,
                'oddtime' => $oddtimeBase + 2,
                'remark' => '担保服务费扣除',
                'change' => 2, // 2支出
                'desc' => '担保服务费扣除' . $orderNo,
                'isnb' => 0,
                'remark1' => '担保服务费扣除' . $productTitle,
                'remark2' => '',
                'is_recharge' => 0,
                'is_dama' => 0,
                'is_upgrade' => 0,
                'is_withdraw' => 0,
                'order_id'    => $orderId,
                'product_id'  => $productId,
            );
            $fuddetailId2 = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData2);
            if (!$fuddetailId2) {
                throw new Exception('创建账变记录失败');
            }


            $updateSql = "UPDATE caipiao_member SET balance = balance - " . $allPrice . " WHERE id = " . $userId . " AND balance >= " . $allPrice . "  ";
            $updateResult = $GLOBALS['db']->query($updateSql);
            if (!$updateResult) {
                throw new Exception('更新用户余额失败，可能余额不足');
            }
            if ($GLOBALS['db']->affected_rows() == 0) {
                throw new Exception('余额不足或用户不存在2');
            }

            // 提交事务
            $GLOBALS['db']->commit();
            return true;
        } catch (Exception $e) {
            // 回滚事务
            $GLOBALS['db']->rollback();
            error_log('购买产品失败: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 积分兑换
     * 1. 扣除用户 EDC 积分（edc_point）
     * 2. 增加用户余额（balance）
     * 3. 加入 caipiao_fuddetail 账变明细表
     * 
     * @param array $user 用户信息
     * @param float $pointsQuantity 兑换的积分数量
     * @return bool 成功返回 true，失败返回 false
     */
    static public function exchange($user, $pointsQuantity)
    {
        // 参数验证
        if (empty($user) || $pointsQuantity <= 0) {
            return false;
        }

        $userId = intval($user['id']);
        $username = $GLOBALS['db']->escape_string($user['username']);

        if ($userId <= 0) {
            return false;
        }

        // 开始事务
        $GLOBALS['db']->startTransaction();

        try {
            // 1. 使用 SELECT ... FOR UPDATE 锁定用户行，防止并发问题
            $lockSql = "SELECT id, username, balance, edc_point, parentid, proxy FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
            $lockResult = $GLOBALS['db']->query($lockSql);
            if ($lockResult === false) {
                throw new Exception('锁定用户行失败');
            }
            $lockedUser = mysqli_fetch_assoc($lockResult);

            if (!$lockedUser) {
                throw new Exception('用户不存在');
            }

            // 2. 重新获取最新的余额和积分（在锁定的情况下，确保获取的是最新值）
            $currentBalance = floatval($lockedUser['balance']);
            $currentEdcPoint = floatval(isset($lockedUser['edc_point']) ? $lockedUser['edc_point'] : 0);

            // 3. 检查 EDC 积分是否足够
            if ($currentEdcPoint < $pointsQuantity) {
                throw new Exception('EDC积分不足');
            }

            // 4. 生成账变单号
            $trano = date('YmdHis') . $userId . rand(10000, 99999);

            // 5. 计算账变前后余额（余额增加）
            $amountBefore = $currentBalance;
            $amountAfter = $currentBalance + $pointsQuantity;

            // 6. 插入账变明细表（增加余额）
            $fuddetailData = array(
                'trano' => $trano,
                'uid' => $userId,
                'username' => $username,
                'parentid' => isset($lockedUser['parentid']) ? intval($lockedUser['parentid']) : 0,
                'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                'type' => 33, // 13 积分兑换（新增类型）
                'typename' => '积分兑换',
                'amount' => $pointsQuantity,
                'amountbefor' => $amountBefore,
                'amountafter' => $amountAfter,
                'dama' => 0.00,
                'oddtime' => time(),
                'remark' => '积分兑换：' . $pointsQuantity . ' EDC积分兑换成余额',
                'change' => 1, // 1收入（余额增加）
                'desc' => '积分兑换：' . $pointsQuantity . ' EDC积分兑换成余额',
                'isnb' => 0,
                'remark1' => '积分兑换：' . $pointsQuantity . ' EDC积分兑换成余额',
                'remark2' => '',
                'is_recharge' => 0,
                'is_dama' => 0,
                'is_upgrade' => 0,
                'is_withdraw' => 0
            );

            $fuddetailId = $GLOBALS['db']->insert('caipiao_fuddetail', $fuddetailData);
            if (!$fuddetailId) {
                throw new Exception('创建账变记录失败');
            }

            // 7. 扣除 EDC 积分并增加余额（在 WHERE 条件中再次检查积分，确保原子性）
            $updateSql = "UPDATE caipiao_member SET edc_point = edc_point - " . $pointsQuantity . ", balance = balance + " . $pointsQuantity . " WHERE id = " . $userId . " AND edc_point >= " . $pointsQuantity;
            $updateResult = $GLOBALS['db']->query($updateSql);
            if (!$updateResult) {
                throw new Exception('更新用户积分失败，可能积分不足');
            }

            // 检查是否真的更新了行（affected_rows）
            if ($GLOBALS['db']->affected_rows() == 0) {
                throw new Exception('EDC积分不足或用户不存在');
            }

            // 提交事务
            $GLOBALS['db']->commit();
            return true;
        } catch (Exception $e) {
            // 回滚事务
            $GLOBALS['db']->rollback();
            error_log('积分兑换失败: ' . $e->getMessage());
            return false;
        }
    }

    static public function submitClaim($user, $claims_text, $claims_img)
    {
        // 参数验证
        if (empty($user) || empty($claims_text) || empty($claims_img)) {
            return '参数不完整';
        }

        $userId = intval($user['id']);
        $username = isset($user['username']) ? $GLOBALS['db']->escape_string($user['username']) : '';

        if ($userId <= 0) {
            return '用户不存在';
        }

        // 查询用户的进行中订单（status = 1）
        $sql = "SELECT * FROM orders WHERE user_id = " . $userId . " AND (status =0 or status =1) LIMIT 1";
        $result = $GLOBALS['db']->query($sql);

        $order = mysqli_fetch_assoc($result);
        if (!$order) {
            return '订单不存在';
        }

        $orderId = intval($order['id']);
        if ($orderId <= 0) {
               return '订单不存在';
        }

        // 插入到 order_claims_record 表
        $claimData = array(
            'order_id' => $orderId,
            'user_id' => $userId,
            'username' => $username,
            'claims_text' => $GLOBALS['db']->escape_string($claims_text),
            'claims_img' => $GLOBALS['db']->escape_string($claims_img),
            'status' => 0  // 0未处理
        );

        $insertId = $GLOBALS['db']->insert('order_claims_record', $claimData);
        if (!$insertId) {
               return '增加失败';
        }

        //更新订单表中的 have_claim 字段为1
        $updateSql = "UPDATE orders SET  have_claim = 1 WHERE id = " . $orderId;
        $updateResult = $GLOBALS['db']->query($updateSql);
        if (!$updateResult) {
               return '更新失败';
        }

        if ($GLOBALS['db']->affected_rows() == 0) {
               return '操作失败';
        }

        return '1';
    }
}
