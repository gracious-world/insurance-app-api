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
// 显式导入 Configs 模型（使用 require_once 确保文件被加载）
if (!class_exists('Configs', false)) {
    require_once APP_PATH . '/application/models/Configs.php';
}
// 支付服务类按需动态加载，不需要在这里预先导入
/**
 * 用户相关 API 控制器
 * 处理 /api/user/ 下的所有接口
 * 使用 BaseAppController，响应格式为 {code, message, data}
 * 
 * Yaf 控制器命名规则：
 * - 文件路径：application/controllers/Api/User.php
 * - 控制器名：Api_User（目录名首字母大写_文件名首字母大写）
 * - 类名：UserController（文件名首字母大写 + Controller）
 * - 完整类名：Api_UserController
 */
class Api_UserController extends BaseAppController
{

    public function init()
    {
        parent::init();
        // BaseAppController 已经处理了 JSON 响应和 CORS
    }

    /**
     * GET /api/user/getUserInfo
     * 获取当前登录用户信息
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 getuserinfoAction
     */
    public function getuserinfoAction() 
    {
        // 根据 token 获得 用户信息
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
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
        $sql ="SELECT * FROM orders WHERE user_id = " . intval($userId) . " and ( status = 1  or status = 2 or status = 0) ORDER BY product_id DESC LIMIT 1";
        $order = $GLOBALS['db']->getRow($sql);

        if($order){
            $user['uservip'] = $order['product_id'];
            $user['vip_level'] = $order['product_id'];
            $user['levelText'] = $order['product_title'];
        } else{
            $user['uservip'] = 0;
            $user['levelText'] ='无职位';
        }
        $userInfo = $user;
        return $this->appSuccess($userInfo);
    }

    /**
     * POST /api/user/updateUserInfo
     * 更新用户信息
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 updateuserinfoAction
     */
    public function updateuserinfoAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
         
        // 获取要更新的字段（从 JSON body 获取）
        $realname = $this->getJsonParam('realname', '');
        $phone = $this->getJsonParam('phone', '');
        $email = $this->getJsonParam('email', '');
        
        // 构建更新 SQL
        $updateFields = [];
        $updateValues = [];
        
        if ($realname !== '') {
            $updateFields[] = "realname = '" . $GLOBALS['db']->escape_string($realname) . "'";
        }
        if ($phone !== '') {
            $updateFields[] = "phone = '" . $GLOBALS['db']->escape_string($phone) . "'";
        }
        if ($email !== '') {
            $updateFields[] = "email = '" . $GLOBALS['db']->escape_string($email) . "'";
        }
        
        // 如果没有要更新的字段，返回错误
        if (empty($updateFields)) {
            return $this->appError('没有要更新的字段', 400);
        }
        
        // 执行更新（根据 getItemById 的实现，使用的是 caipiao_member 表，id 字段）
        // 先检查用户是否存在
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        
        // 更新数据库（使用 caipiao_member 表，id 字段）
        $sql = "UPDATE caipiao_member SET " . implode(', ', $updateFields) . " WHERE id = " . intval($userId) . " LIMIT 1";
        $result = $GLOBALS['db']->query($sql);
        
        if ($result) {
            // 重新获取更新后的用户信息
            $updatedUser = user::getItemById($userId);
            return $this->appSuccess($updatedUser, '更新成功');
        } else {
            return $this->appError('更新失败', 500);
        }
    }


    /**
     * GET /api/user/getWithdrawAccounts
     * 获取用户提现账户列表
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 getwithdrawaccountsAction
     */
    /**getwithdrawAction
     * GET /api/user/getWithdrawAccounts
     * 获取用户提现账户列表
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 getwithdrawaccountsAction
     */
    public function getwithdrawaccountsAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        // 查询提现账户表（如果表不存在，返回空数组）
        $sql = "SELECT * FROM caipiao_banklist WHERE uid = " . intval($userId) . " ORDER BY id DESC";
        
        // 使用 getAll 方法获取多条记录
        $withdrawAccounts = $GLOBALS['db']->getAll($sql);
        
        // 如果查询失败或没有数据，返回空数组
        if ($withdrawAccounts === false || !is_array($withdrawAccounts)) {
            $withdrawAccounts = [];
        }
        
        return $this->appSuccess($withdrawAccounts);
    }

    /**
     * POST /api/user/bindWithdrawAccount
     * 绑定提现账户（银行卡或USDT）
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 bindwithdrawaccountAction
     */
    public function bindwithdrawaccountAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        // 获取用户信息
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        
        $username = isset($user['username']) ? $user['username'] : '';
        if (empty($username)) {
            return $this->appError('用户信息不完整', 400);
        }
        
        // 获取请求参数
        $type = $this->getJsonParam('type', '');
        $accountId = $this->getJsonParam('id', 0); // 编辑时的账户ID
        $bankcode = $this->getJsonParam('bankcode', '');

        // 验证类型
        if ($type  == 'card' ) {
            $bankcode ='bank';
        } elseif($type  == 'usdt' ) {

        } elseif($type  == 'kdpay' ) {
            $bankcode ='kdpay';
        }
        elseif($type  == 'jdpay' ) {
            $bankcode ='jdpay';
        }
        else{
            return $this->appError('账户类型无效，必须是 card 或 usdt  或 kdpay ', 400);
        }
        
        // 获取公共字段
        $bankname = $this->getJsonParam('bankname', '');
        $banknumber = $this->getJsonParam('banknumber', '');
        $accountname = $this->getJsonParam('accountname', '');
       // $bankcode = $this->getJsonParam('bankcode', '');
        
        // 验证必填字段
        if (empty($bankname)) {
            return $this->appError('银行名称不能为空', 400);
        }
        if (empty($banknumber)) {
            return $this->appError('账户号码不能为空', 400);
        }
        if (empty($accountname)) {
            return $this->appError('开户姓名不能为空', 400);
        }
        if (empty($bankcode)) {
            return $this->appError('银行代码不能为空', 400);
        }
        
        // 可选字段
        $bankbranch = $this->getJsonParam('bankbranch', '');
        $bankaddress = $this->getJsonParam('bankaddress', '');
        
        // 判断是新增还是编辑
        $isEdit = !empty($accountId) && intval($accountId) > 0;
        
        if ($isEdit) {
            // 编辑模式：更新现有账户
            // 先检查账户是否存在且属于当前用户
            $checkSql = "SELECT id FROM caipiao_banklist WHERE id = " . intval($accountId) . " AND uid = " . intval($userId) . " LIMIT 1";
            $existingAccount = $GLOBALS['db']->getRow($checkSql);
            if (!$existingAccount) {
                return $this->appError('账户不存在或无权限', 404);
            }
            
            // 构建更新SQL
            $updateFields = array(
                "bankname = '" . $GLOBALS['db']->escape_string($bankname) . "'",
                "banknumber = '" . $GLOBALS['db']->escape_string($banknumber) . "'",
                "accountname = '" . $GLOBALS['db']->escape_string($accountname) . "'",
                "bankcode = '" . $GLOBALS['db']->escape_string($bankcode) . "'",
                "update_time = " . time()
            );
            
            if ($bankbranch !== '') {
                $updateFields[] = "bankbranch = '" . $GLOBALS['db']->escape_string($bankbranch) . "'";
            }
            if ($bankaddress !== '') {
                $updateFields[] = "bankaddress = '" . $GLOBALS['db']->escape_string($bankaddress) . "'";
            }
            
            $updateSql = "UPDATE caipiao_banklist SET " . implode(', ', $updateFields) . 
                        " WHERE id = " . intval($accountId) . " AND uid = " . intval($userId) . " LIMIT 1";
            
            $result = $GLOBALS['db']->query($updateSql);
            
            if ($result) {
                // 重新获取更新后的账户信息
                $sql = "SELECT * FROM caipiao_banklist WHERE id = " . intval($accountId) . " LIMIT 1";
                $updatedAccount = $GLOBALS['db']->getRow($sql);
                return $this->appSuccess($updatedAccount, '更新成功');
            } else {
                return $this->appError('更新失败', 500);
            }
        } else {
            // 新增模式：插入新账户
            $insertData = array(
                'uid' => intval($userId),
                'username' => $GLOBALS['db']->escape_string($username),
                'bankname' => $GLOBALS['db']->escape_string($bankname),
                'banknumber' => $GLOBALS['db']->escape_string($banknumber),
                'accountname' => $GLOBALS['db']->escape_string($accountname),
                'bankcode' => $GLOBALS['db']->escape_string($bankcode),
                'isdefault' => 0,
                'state' => 1, // 0=审核中
                'date' => date('Y-m-d H:i:s'),
                'update_time' => time()
            );
            
            if ($bankbranch !== '') {
                $insertData['bankbranch'] = $GLOBALS['db']->escape_string($bankbranch);
            }
            if ($bankaddress !== '') {
                $insertData['bankaddress'] = $GLOBALS['db']->escape_string($bankaddress);
            }
            
            $newId = $GLOBALS['db']->insert('caipiao_banklist', $insertData);
            
            if ($newId) {
                // 获取新插入的账户信息
                $sql = "SELECT * FROM caipiao_banklist WHERE id = " . intval($newId) . " LIMIT 1";
                $newAccount = $GLOBALS['db']->getRow($sql);
                return $this->appSuccess($newAccount, '添加成功');
            } else {
                return $this->appError('添加失败', 500);
            }
        }
    }

    /**
     * POST /api/user/delBank
     * 根据传过来的ID删除银行卡
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 delbankAction
     */
    public function delbankAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        // 获取要删除的账户ID
        $accountId = $this->getJsonParam('id', 0);
        if (empty($accountId) || intval($accountId) <= 0) {
            return $this->appError('账户ID无效', 400);
        }
        
        // 先检查账户是否存在且属于当前用户
        $checkSql = "SELECT id FROM caipiao_banklist WHERE id = " . intval($accountId) . " AND uid = " . intval($userId) . " LIMIT 1";
        $existingAccount = $GLOBALS['db']->getRow($checkSql);
        if (!$existingAccount) {
            return $this->appError('账户不存在或无权限', 404);
        }
        
        // 删除账户
        $deleteSql = "DELETE FROM caipiao_banklist WHERE id = " . intval($accountId) . " AND uid = " . intval($userId) . " LIMIT 1";
        $result = $GLOBALS['db']->query($deleteSql);
        
        if ($result) {
            return $this->appSuccess(null, '删除成功');
        } else {
            return $this->appError('删除失败', 500);
        }
    }


    /** 我的团队  */
    public function myteamAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $reData = [];
        $user = user::getItemById($userId);
        //获得上级账号
        if($user['parentid'] > 0){
            $parentUser = user::getItemById($user['parentid']);
            $parentUsername = $parentUser['username'];
            //将上级账号中间两位用*替换
            $parentUsername = substr($parentUsername, 0, 2) . '****' . substr($parentUsername, -2);
            $reData['parentUsername'] = $parentUsername;
        } else {
            $reData['parentUsername'] = '-';
        }

        //团队总注册人数 直属推荐人数
        //直属购买套餐人数  初始化值为0
        // 说明：
        // - teamTotalCount：当前用户ID在其它会员的 parent_tree 中出现的次数（即全部下级人数）
        // - directReferralCount：直属下级人数（parentid = 当前用户ID）
        // - directPackageCount：直属下级中已购买套餐人数（orders.status in 1,2）
        $teamTotalCount = 0;
        $directReferralCount = 0;
        $directPackageCount = 0;

        // parent_tree 由注册时拼接：上级parent_tree + ',' + 上级id
        // 为兼容可能存在的前/后逗号，统一用 CONCAT(',', parent_tree, ',') 包裹后做 LIKE 匹配
        $treeLike = "%," . intval($userId) . ",%";
        $teamTotalSql = "SELECT COUNT(1) AS cnt FROM caipiao_member WHERE CONCAT(',', IFNULL(parent_tree,''), ',') LIKE '" . $GLOBALS['db']->escape_string($treeLike) . "'";
        $teamTotalRow = $GLOBALS['db']->getRow($teamTotalSql);
        $teamTotalCount = intval($teamTotalRow ? $teamTotalRow['cnt'] : 0);

        $directReferralSql = "SELECT COUNT(1) AS cnt FROM caipiao_member WHERE parentid = " . intval($userId);
        $directReferralRow = $GLOBALS['db']->getRow($directReferralSql);
        $directReferralCount = intval($directReferralRow ? $directReferralRow['cnt'] : 0);

        // 直属购买套餐人数：直属下级在 orders 中存在 status=1/2 的订单（任意一单即视为已购买）
        $directPackageSql = "SELECT COUNT(DISTINCT m.id) AS cnt
            FROM caipiao_member m
            INNER JOIN orders o ON o.user_id = m.id AND (o.status = 1 OR o.status = 2)
            WHERE m.parentid = " . intval($userId);
        $directPackageRow = $GLOBALS['db']->getRow($directPackageSql);
        $directPackageCount = intval($directPackageRow ? $directPackageRow['cnt'] : 0);

        // 可选：团队购买套餐人数（下级中已购买过套餐的人数）
        $teamPackageSql = "SELECT COUNT(DISTINCT o.user_id) AS cnt
            FROM orders o
            INNER JOIN caipiao_member m ON m.id = o.user_id
            WHERE (o.status = 1 OR o.status = 2)
              AND CONCAT(',', IFNULL(m.parent_tree,''), ',') LIKE '" . $GLOBALS['db']->escape_string($treeLike) . "'";
        $teamPackageRow = $GLOBALS['db']->getRow($teamPackageSql);
        $reData['teamPackageCount'] = intval($teamPackageRow ? $teamPackageRow['cnt'] : 0);
        

        $reData['user'] = $user;
        $reData['teamTotalCount'] = $teamTotalCount;
        $reData['directReferralCount'] = $directReferralCount;
        $reData['directPackageCount'] = $directPackageCount;
        //查询当前订单 

        $currentOrder = $GLOBALS['db']->getRow("SELECT * FROM orders WHERE user_id = " . intval($userId) . " and (status =0 or status =1)  ORDER BY id DESC LIMIT 1");
        $reData['currentOrder'] = $currentOrder;

        // 直属下级列表（供 PC 端团队页表格展示）
        // 结构尽量贴近 pc/my/team.vue 现有字段：username、purchased_package、is_insured、teamInfo、directInfo
        $membersSql = "SELECT
                    m.id,
                    m.username,
                    (SELECT o.product_title
                        FROM orders o
                        WHERE o.user_id = m.id AND (o.status = 1 OR o.status = 2)
                        ORDER BY o.id DESC
                        LIMIT 1) AS purchased_package,
                    (SELECT o.status
                        FROM orders o
                        WHERE o.user_id = m.id AND (o.status = 0 OR o.status = 1)
                        ORDER BY o.id DESC
                        LIMIT 1) AS insure_status,
                    (SELECT COUNT(1)
                        FROM caipiao_member x
                        WHERE CONCAT(',', IFNULL(x.parent_tree,''), ',') LIKE CONCAT('%,', m.id, ',%')
                    ) AS team_total_count,
                    (SELECT COUNT(1)
                        FROM caipiao_member d
                        WHERE d.parentid = m.id
                    ) AS direct_referral_count,
                    (SELECT COUNT(DISTINCT dm.id)
                        FROM caipiao_member dm
                        INNER JOIN orders od ON od.user_id = dm.id AND (od.status = 1 OR od.status = 2)
                        WHERE dm.parentid = m.id
                    ) AS direct_package_count
                FROM caipiao_member m
                WHERE m.parentid = " . intval($userId) . "
                ORDER BY m.id DESC";

        $memberRows = $GLOBALS['db']->getAll($membersSql);
        if (!$memberRows) $memberRows = [];
        $members = [];
        foreach ($memberRows as $mr) {
            $insured = (isset($mr['insure_status']) && strval($mr['insure_status']) !== '') ? (intval($mr['insure_status']) === 1) : false;
            $teamTotal = isset($mr['team_total_count']) ? intval($mr['team_total_count']) : 0;
            $directRef = isset($mr['direct_referral_count']) ? intval($mr['direct_referral_count']) : 0;
            $directPkg = isset($mr['direct_package_count']) ? intval($mr['direct_package_count']) : 0;
            $members[] = [
                'id' => intval($mr['id']),
                'username' => isset($mr['username']) ? $mr['username'] : '',
                'purchased_package' => isset($mr['purchased_package']) ? $mr['purchased_package'] : '',
                'is_insured' => $insured ? 1 : 0,
                'teamInfo' => '团队 ' . $teamTotal,
                'directInfo' => '直属 ' . $directRef . ' / 购套 ' . $directPkg,
            ];
        }
        $reData['members'] = $members;

        return $this->appSuccess($reData);

    }

    /**
     * GET /api/user/directteam
     * 直属下级列表（parentid = 当前用户ID）
     * 返回字段包含：是否购买套餐、当前是否受保（基于 orders.status）
     */
    public function directteamAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }

        // GET 参数：兼容 /api/user/directteam?page=1&pageSize=20
        // GET 参数：兼容 Yaf/Rewrite，直接从 $_GET 读取最稳
        $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $pageSize = isset($_GET['pageSize']) ? intval($_GET['pageSize']) : 20;
        if ($page < 1) $page = 1;
        if ($pageSize < 1) $pageSize = 20;
        if ($pageSize > 100) $pageSize = 100;
        $offset = ($page - 1) * $pageSize;

        // 支持钻取：可选传 id/parentid/username
        // - 不传：展示当前登录用户的直属下级
        // - 传：展示指定上级的直属下级（仅允许在当前用户的下级树内）
        $targetParentId = intval($userId);
        $idParam = isset($_GET['id']) ? trim(strval($_GET['id'])) : '';
        $parentidParam = isset($_GET['parentid']) ? trim(strval($_GET['parentid'])) : '';
        $parentUsernameParam = isset($_GET['username']) ? trim(strval($_GET['username'])) : '';
        if ($idParam !== '' || $parentidParam !== '' || $parentUsernameParam !== '') {
            if ($idParam !== '' && is_numeric($idParam)) {
                $targetParentId = intval($idParam);
            } elseif ($parentidParam !== '' && is_numeric($parentidParam)) {
                $targetParentId = intval($parentidParam);
            } elseif ($parentUsernameParam !== '') {
                $row = $GLOBALS['db']->getRow(
                    "SELECT id FROM caipiao_member WHERE username = '" . $GLOBALS['db']->escape_string($parentUsernameParam) . "' LIMIT 1"
                );
                if ($row && isset($row['id'])) {
                    $targetParentId = intval($row['id']);
                }
            }

            if ($targetParentId <= 0) {
                return $this->appError('无效上级', 400);
            }

            // 校验目标上级属于当前用户的下级树（避免越权）
            $canAccessSql = "SELECT id
                FROM caipiao_member
                WHERE id = " . intval($targetParentId) . "
                  AND (
                    id = " . intval($userId) . "
                    OR CONCAT(',', IFNULL(parent_tree,''), ',') LIKE CONCAT('%,', " . intval($userId) . ", ',%')
                  )
                LIMIT 1";
            $canAccessRow = $GLOBALS['db']->getRow($canAccessSql);
            if (!$canAccessRow) {
                return $this->appError('无权限查看该用户下级', 403);
            }
        }

        // 上级统计信息（用于前端展示）
        $parentInfoSql = "SELECT
                m.id,
                m.username,
                (SELECT COUNT(1)
                    FROM caipiao_member x
                    WHERE CONCAT(',', IFNULL(x.parent_tree,''), ',') LIKE CONCAT('%,', m.id, ',%')
                ) AS team_total_count,
                (SELECT COUNT(1)
                    FROM caipiao_member d
                    WHERE d.parentid = m.id
                ) AS direct_referral_count,
                (SELECT COUNT(DISTINCT dm.id)
                    FROM caipiao_member dm
                    INNER JOIN orders od ON od.user_id = dm.id AND (od.status = 1 OR od.status = 2)
                    WHERE dm.parentid = m.id
                ) AS direct_package_count
            FROM caipiao_member m
            WHERE m.id = " . intval($targetParentId) . " LIMIT 1";
        $parentRow = $GLOBALS['db']->getRow($parentInfoSql);

        // 直属下级总数
        $totalRow = $GLOBALS['db']->getRow("SELECT COUNT(1) AS cnt FROM caipiao_member WHERE parentid = " . intval($targetParentId));
        $total = intval($totalRow ? $totalRow['cnt'] : 0);

        // 列表：使用子查询补齐订单信息（直属下级通常数量不大，性能可接受）
        $sql = "SELECT
                    m.id,
                    m.username,
                    m.regtime,
                    (SELECT COUNT(1)
                        FROM caipiao_member x
                        WHERE CONCAT(',', IFNULL(x.parent_tree,''), ',') LIKE CONCAT('%,', m.id, ',%')
                    ) AS team_total_count,
                    (SELECT COUNT(1)
                        FROM caipiao_member d
                        WHERE d.parentid = m.id
                    ) AS direct_referral_count,
                    (SELECT COUNT(DISTINCT dm.id)
                        FROM caipiao_member dm
                        INNER JOIN orders od ON od.user_id = dm.id AND (od.status = 1 OR od.status = 2)
                        WHERE dm.parentid = m.id
                    ) AS direct_package_count,
                    (SELECT o.product_title
                        FROM orders o
                        WHERE o.user_id = m.id AND (o.status = 1 OR o.status = 2)
                        ORDER BY o.id DESC
                        LIMIT 1) AS purchased_package,
                    (SELECT o.status
                        FROM orders o
                        WHERE o.user_id = m.id AND (o.status = 0 OR o.status = 1)
                        ORDER BY o.id DESC
                        LIMIT 1) AS insure_status
                FROM caipiao_member m
                WHERE m.parentid = " . intval($targetParentId) . "
                ORDER BY m.id DESC
                LIMIT " . intval($offset) . ", " . intval($pageSize);

        $list = $GLOBALS['db']->getAll($sql);
        if (!$list) $list = [];

        // 格式化输出
        $rows = [];
        foreach ($list as $row) {
            $insured = (isset($row['insure_status']) && strval($row['insure_status']) !== '') ? (intval($row['insure_status']) === 1) : false;
            $rows[] = [
                'id' => intval($row['id']),
                'username' => isset($row['username']) ? $row['username'] : '',
                'regtime' => isset($row['regtime']) ? intval($row['regtime']) : 0,
                'purchasedPackage' => isset($row['purchased_package']) ? $row['purchased_package'] : '',
                'isInsured' => $insured ? 1 : 0,
                'teamTotalCount' => isset($row['team_total_count']) ? intval($row['team_total_count']) : 0,
                'directReferralCount' => isset($row['direct_referral_count']) ? intval($row['direct_referral_count']) : 0,
                'directPackageCount' => isset($row['direct_package_count']) ? intval($row['direct_package_count']) : 0,
            ];
        }

        return $this->appSuccess([
            'parent' => [
                'id' => $parentRow ? intval($parentRow['id']) : intval($targetParentId),
                'username' => $parentRow && isset($parentRow['username']) ? $parentRow['username'] : '',
                'teamTotalCount' => $parentRow && isset($parentRow['team_total_count']) ? intval($parentRow['team_total_count']) : 0,
                'directReferralCount' => $parentRow && isset($parentRow['direct_referral_count']) ? intval($parentRow['direct_referral_count']) : 0,
                'directPackageCount' => $parentRow && isset($parentRow['direct_package_count']) ? intval($parentRow['direct_package_count']) : 0,
            ],
            'list' => $rows,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    /** 修改资金密码 */
    public function changeTradePasswordAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        $oldPassword = $this->getJsonParam('oldPassword', '');
        $newPassword = $this->getJsonParam('newPassword', '');
        if ($user['tradepassword']  && empty($oldPassword)) {
            return $this->appError('请输入原资金密码', 400);
        }
        if ($user['tradepassword']  && $user['tradepassword'] != md5($oldPassword)) {
            return $this->appError('原资金密码错误', 400);
        }
        if (empty($newPassword)) {
            return $this->appError('请输入新资金密码', 400);
        }
        if (strlen($newPassword) < 6) {
            return $this->appError('新资金密码长度不能小于6位', 400);
        }

        // 更新资金密码
        $newPasswordMd5 = md5($newPassword);
        $sql = "UPDATE caipiao_member SET tradepassword = '" . $GLOBALS['db']->escape_string($newPasswordMd5) . "' WHERE id = " . intval($userId) . " LIMIT 1";
        $result = $GLOBALS['db']->query($sql);
        
        if (!$result) {
            return $this->appError('修改失败', 500);
        }
        
        return $this->appSuccess('修改成功');
    }

    /** 修改 登陆密码 ***/
    public function changeLoginPasswordAction() 
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        $oldPassword = $this->getJsonParam('oldPassword', '');
        $newPassword = $this->getJsonParam('newPassword', '');
        if ($user['password']  && empty($oldPassword)) {    
            return $this->appError('请输入原登录密码', 400);
        }
        if ($user['password']  && $user['password'] != md5($oldPassword)) {
            return $this->appError('原登录密码错误', 400);
        }
        if (empty($newPassword)) {
            return $this->appError('请输入新登录密码', 400);
        }
        if (strlen($newPassword) < 8) {
            return $this->appError('新登录密码长度不能小于8位', 400);
        }
        /** 更新登录密码 */
        $newPasswordMd5 = md5($newPassword);
        $sql = "UPDATE caipiao_member SET password = '" . $GLOBALS['db']->escape_string($newPasswordMd5) . "' WHERE id = " . intval($userId) . " LIMIT 1";
        $result = $GLOBALS['db']->query($sql);
        if (!$result) {
            return $this->appError('修改失败', 500);
        }
        return $this->appSuccess('修改成功');
    }

    /** 我的信息  */
    public function myinfoAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        //取得订单记录 
        $sql = "SELECT * FROM orders WHERE user_id = " . intval($userId) . " ORDER BY id DESC";
        $orders = $GLOBALS['db']->getAll($sql);
        $reData['orders'] = $orders;
        return $this->appSuccess($reData);
    }

    //返回用户余额和积分 
    public function getBalanceAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        $reData['balance'] = $user['balance'];
        $reData['edc_point'] = $user['edc_point'];
        return $this->appSuccess($reData, '获取成功');
    }

    /*** 充值  */
    public function rechargeAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        // 获取请求参数
        $amount = floatval($this->getJsonParam('amount', 0));
        $channel_id = intval($this->getJsonParam('channel_id', 0));
        $remarks = $this->getJsonParam('remarks', '');

        // 参数验证
        if ($amount <= 0) {
            return $this->appError('充值金额必须大于0', 400);
        }

        if ($channel_id <= 0) {
            return $this->appError('请选择充值渠道', 400);
        }

        // 获取充值渠道信息
        $channel = $GLOBALS['db']->getRow("SELECT * FROM caipao_paychannel WHERE id = " . $channel_id . " AND status != 0");
        if (!$channel) {
            return $this->appError('充值渠道不存在或已停用', 404);
        }

            // 验证金额范围
            $minAmount = floatval(isset($channel['min_amount']) ? $channel['min_amount'] : 0);
            $maxAmount = floatval(isset($channel['max_amount']) ? $channel['max_amount'] : 0);
        if ($minAmount > 0 && $amount < $minAmount) {
            return $this->appError('充值金额不能小于' . $minAmount, 400);
        }
        if ($maxAmount > 0 && $amount > $maxAmount) {
            return $this->appError('充值金额不能大于' . $maxAmount, 400);
        }

        // 开始事务
        $GLOBALS['db']->startTransaction();

        try {
            // 锁定用户行，获取最新余额
            $lockSql = "SELECT id, username, balance, parentid, proxy, groupid FROM caipiao_member WHERE id = " . $userId . " LIMIT 1 FOR UPDATE";
            $lockResult = $GLOBALS['db']->query($lockSql);
            if ($lockResult === false) {
                throw new Exception('锁定用户行失败');
            }
            $lockedUser = mysqli_fetch_assoc($lockResult);
            
            if (!$lockedUser) {
                throw new Exception('用户不存在');
            }

            // 获取用户当前余额
            $currentBalance = floatval(isset($lockedUser['balance']) ? $lockedUser['balance'] : 0);

            // 生成订单号：日期时间 + 用户ID + 随机数
            $trano = date('YmdHis') . $userId . rand(10000, 99999);

            // 获取用户组名称
            $usergroup = '';
 

            // 准备充值记录数据
            $rechargeData = array(
                'uid' => $userId,
                'username' => $GLOBALS['db']->escape_string($lockedUser['username']),
                'proxy' => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '',
                'parentid' => intval(isset($lockedUser['parentid']) ? $lockedUser['parentid'] : 0),
                'usergroup' => $usergroup,
                'type' => intval(isset($channel['type']) ? $channel['type'] : 0),
                'typename' => $GLOBALS['db']->escape_string(isset($channel['title']) ? $channel['title'] : ''),
                'trano' => $trano,
                'threetrano' => '',
                'amount' => $amount,
                'fee' => 0.00,
                'actualamount' => $amount,
                'actualfee' => 0.00,
                'oldaccountmoney' => $currentBalance,
                'newaccountmoney' => $currentBalance, // 待审核，暂不变更余额
                'remark' => $GLOBALS['db']->escape_string($remarks),
                'payname' => isset($channel['title']) ? $GLOBALS['db']->escape_string($channel['title']) : '',
                'fuyanma' => rand(100000, 999999), // 附言码
                'isauto' => 1, // 1自动
                'sdtype' => 0,
                'state' => 0, // 0未审核
                'oddtime' => time(),
                'stateadmin' => '',
                'isfirst' => 0,
                'istwo' => 0,
                'isthree' => 0,
                'is_fourth' => 0,
                'is_fifth' => 0,
                'isnb' => intval(isset($lockedUser['isnb']) ? $lockedUser['isnb'] : 0),
                'remark1' => $GLOBALS['db']->escape_string($remarks),
                'remark2' => '',
                'is_recharge' => 1,
                'is_dama' => 0,
                'is_upgrade' => 0,
                'deposit_sequence' => '',
                'created_at' => date('Y-m-d H:i:s')
            );

            // 插入充值记录
            $rechargeId = $GLOBALS['db']->insert('caipiao_recharge', $rechargeData);
            if (!$rechargeId) {
                throw new Exception('创建充值记录失败');
            }

            // 提交事务（先提交事务，再调用支付接口，避免长时间锁定）
            $GLOBALS['db']->commit();
            
            // 判断是否需要调用三方支付接口
            $payUrl = null;
            $thirdOrderNo = null;
            $payError = null; // 支付接口调用错误信息
            if($channel['type'] == '2' && $channel['status'] == '1'){
                // 获取支付渠道代码
                $payCode = isset($channel['code']) ? strtolower(trim($channel['code'])) : '';
                
                if(!empty($payCode)){
                    // 根据 code 动态加载对应的支付服务类
                    // 类名规则：{code}Service，例如：kdpay -> kdpayService, jdpay -> jdpayService
                    $serviceClassName = $payCode . 'Service';
                    $serviceFilePath = APP_PATH . '/application/services/pay/' . $serviceClassName . '.php';
                    
                    // 检查服务类文件是否存在
                    if(!file_exists($serviceFilePath)){
                        $payError = "支付服务类文件不存在: {$serviceFilePath}";
                    } else {
                        // 加载服务类文件
                        if(!class_exists($serviceClassName, false)){
                            require_once $serviceFilePath;
                        }
                        
                        // 检查服务类是否存在
                        if(!class_exists($serviceClassName)){
                            $payError = "支付服务类不存在: {$serviceClassName}";
                        } else {
                            // 获取配置信息
                            $userCode = isset($channel['account_number']) ? $channel['account_number'] : '';
                            $signKey = isset($channel['configs']) ? $channel['configs'] : '';
                            
                            if(empty($userCode) || empty($signKey)){
                                $payError = "{$payCode} 配置信息不完整（商户号或密钥缺失）";
                            } else {
                                // 从配置中获取回调地址基础URL
                                $configs = Configs::getConfigs();
                                $daishouNotifyUrl = isset($configs['daishou_notify_url']) ? trim($configs['daishou_notify_url']) : '';
                                
                                if(empty($daishouNotifyUrl)){
                                    $payError = "回调地址配置 daishou_notify_url 未设置";
                                } else {
                                    // 确保URL以 / 结尾，然后拼接支付代码
                                    $callbackUrl = rtrim($daishouNotifyUrl, '/') . '/' . $payCode;
                                    
                                    // 动态调用支付服务类的 createOrder 方法
                                    if(!method_exists($serviceClassName, 'createOrder')){
                                        $payError = "支付服务类 {$serviceClassName} 不存在 createOrder 方法";
                                    } else {
                                        try {
                                            $payResult = call_user_func_array(
                                                array($serviceClassName, 'createOrder'),
                                                array(
                                                    $userCode,      // 商户号
                                                    $trano,         // 商户订单号
                                                    $amount,        // 支付金额
                                                    $callbackUrl,   // 回调地址
                                                    $signKey        // 签名密钥
                                                )
                                            );
                                            
                                            if($payResult['success'] && !empty($payResult['payUrl'])){
                                                $payUrl = $payResult['payUrl'];
                                                $thirdOrderNo = isset($payResult['orderNo']) ? $payResult['orderNo'] : '';
                                                
                                                // 更新充值记录的第三方订单号
                                                if(!empty($thirdOrderNo)){
                                                    $updateSql = "UPDATE caipiao_recharge SET threetrano = '" . $GLOBALS['db']->escape_string($thirdOrderNo) . "' WHERE id = " . intval($rechargeId);
                                                    $GLOBALS['db']->query($updateSql);
                                                }
                                            } else {
                                                $payError = isset($payResult['message']) ? $payResult['message'] : '支付接口调用失败，未返回支付链接';
                                            }
                                        } catch (Exception $e) {
                                            $payError = "支付接口调用异常: " . $e->getMessage();
                                            error_log("支付接口调用失败 ({$payCode}): " . $e->getMessage());
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
            
            // 构建返回数据
            $returnData = array(
                'id' => $rechargeId,
                'trano' => $trano,
                'amount' => $amount,
                'state' => 0
            );
            
            // 如果有支付URL，添加到返回数据中
            if(!empty($payUrl)){
                $returnData['payUrl'] = $payUrl;
                $returnData['thirdOrderNo'] = $thirdOrderNo;
            }
            
            // 如果有支付错误信息，添加到返回数据中
            if(!empty($payError)){
                $returnData['payError'] = $payError;
            }
            
            // 根据是否有支付URL或错误信息，返回不同的消息
            if(!empty($payUrl)){
                return $this->appSuccess($returnData, '支付订单创建成功');
            } elseif(!empty($payError)){
                return $this->appSuccess($returnData, '充值申请提交成功，但支付接口调用失败: ' . $payError);
            } else {
                return $this->appSuccess($returnData, '充值申请提交成功，等待审核');
            }

        } catch (Exception $e) {
            // 回滚事务
            $GLOBALS['db']->rollBack();
            return $this->appError('充值失败: ' . $e->getMessage(), 400);
        }
    }

    public function getFinanceInfoAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        //取得订单记录 
        $sql = "SELECT * FROM orders WHERE user_id = " . intval($userId) . " ORDER BY id DESC";
        $orders = $GLOBALS['db']->getAll($sql);
        $reData['orders'] = $orders;

        //取得个人信息 
        $reData['user'] = $user;
        return $this->appSuccess($reData);    
    }

    /**
     * POST /api/user/gamerecord
     * 取得游戏记录列表
     * 注意：Yaf 会将 action 名称转换为全小写，所以方法名必须是 gamerecordAction
     */
    public function gamerecordAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }

        // 获取请求参数
        $start_time = $this->getJsonParam('start_time', '');
        $end_time = $this->getJsonParam('end_time', '');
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
        $sql = "SELECT * FROM casino_gamerecord WHERE username = '" . $user['username']."'";
        $sql2 = "SELECT COUNT(*) as total FROM casino_gamerecord WHERE username = '" . $user['username']."'";
        
        $where = "";
        
        // 时间范围筛选
        if ($start_time && $start_time != '') {
            $where .= " AND bet_time >= '" . $GLOBALS['db']->escape_string($start_time) . "'";
        }
        if ($end_time && $end_time != '') {
            $where .= " AND bet_time <= '" . $GLOBALS['db']->escape_string($end_time) . "'";
        }
        
        $sql .= $where;
        $sql2 .= $where;
        
        // 按投注时间倒序排列
        $sql .= " ORDER BY bet_time DESC LIMIT " . $start . ", " . $page_size;
        
        // 获取记录列表
        $records = $GLOBALS['db']->getAll($sql);
        if ($records === false || !is_array($records)) {
            $records = [];
        }
        
        // 获取总数
        $totalResult = $GLOBALS['db']->getRow($sql2);
        $total = isset($totalResult['total']) ? intval($totalResult['total']) : 0;
        
        $data = [
            'list' => $records,
            'total' => $total,
            'page' => $page,
            'page_size' => $page_size
        ];
        
        return $this->appSuccess($data);
    }


    public function claimAction()
    {
        $userId = $this->requireUserId();
        $order_id = $this->getJsonParam('order_id', 0);

        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        $claims_text = $this->getJsonParam('claims_text', '');
        $claims_img = $this->getJsonParam('claims_img', '');

        if(empty($claims_text)) {
            return $this->appError('请输入理赔备注', 400);
        }
        if(empty($claims_img)) {
            return $this->appError('请上传理赔截图', 400);
        }

        //判断是否已经提交过理赔
        $sql = "SELECT * FROM order_claims_record WHERE user_id = " . intval($userId) . " AND status = 0 and order_id = " . intval($order_id)   ;
        $result = $GLOBALS['db']->getRow($sql);
        if($result) {
            return $this->appError('您有尚未处理的理赔申请，请等待审核', 400);
        }
        $res = fin::submitClaim($user, $claims_text, $claims_img); 
        
        if($res =='1') {
            return $this->appSuccess('理赔提交成功,请等待审核');
        } else {
            return $this->appError('理赔提交失败'.$res, 400);
        }
 


    }

//提现操作
    public function withdrawAction()
    {
        // 必须登录
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }

        // 获取用户信息
        $user = user::getItemById($userId);
        if (!$user || (isset($user['islock']) && $user['islock'] == 1)) {
            return $this->appError('用户不存在或已被禁用', 404);
        }

        // 获取提交参数（来自 JSON body）
        $accountId       = intval($this->getJsonParam('account_id', 0));
        $amount          = floatval($this->getJsonParam('amount', 0));
        $paymentPassword = $this->getJsonParam('payment_password', '');
        $captcha         = $this->getJsonParam('captcha', '');
        $captchaToken    = $this->getJsonParam('captcha_token', '');

        // 基础校验
        if ($accountId <= 0) {
            return $this->appError('请选择收款账户', 400);
        }

        if ($amount <= 0) {
            return $this->appError('提现金额必须大于0', 400);
        }

        // 前端文案最小提现金额为 100，这里同步做一层校验
        if ($amount < 100) {
            return $this->appError('最小提现金额为100', 400);
        }

        if (empty($paymentPassword)) {
            return $this->appError('请输入资金密码', 400);
        }

        // 校验资金密码（兼容明文或已 MD5 加密的情况，参考积分兑换逻辑）
        $userPayPwd = isset($user['tradepassword']) ? $user['tradepassword'] : '';
        if (empty($userPayPwd)) {
            return $this->appError('未设置资金密码，请先设置', 400);
        }
        if ($userPayPwd != $paymentPassword && $userPayPwd != md5($paymentPassword)) {
            return $this->appError('资金密码错误', 400);
        }

        // 校验验证码
        if (empty($captcha) || empty($captchaToken)) {
            return $this->appError('请输入验证码', 400);
        }

        $captchaKey = 'captcha:' . $captchaToken;
        $storedCode = null;

        // 与 /api/index/createCaptcha 保持一致的存储方式
        if (isset($this->redis) && $this->redis instanceof Redis) {
            $storedCode = $this->redis->get($captchaKey);
        } else {
            $stored = $this->session->__get($captchaKey);
            if (is_array($stored) && isset($stored['value'], $stored['expire'])) {
                if ($stored['expire'] >= time()) {
                    $storedCode = $stored['value'];
                }
            }
        }

        if (empty($storedCode)) {
            return $this->appError('验证码已过期，请重新获取', 400);
        }

        if (strtolower($storedCode) !== strtolower($captcha)) {
            return $this->appError('验证码错误', 400);
        }

        // 校验通过后删除验证码，防止重复使用
        if (isset($this->redis) && $this->redis instanceof Redis) {
            $this->redis->del($captchaKey);
        } else {
            $this->session->__unset($captchaKey);
        }

        // 查询提现账户信息（caipiao_banklist）
        $accountSql = "SELECT * FROM caipiao_banklist WHERE id = " . intval($accountId) . " AND uid = " . intval($userId) . " LIMIT 1";
        $account = $GLOBALS['db']->getRow($accountSql);
        if (!$account) {
            return $this->appError('提现账户不存在', 404);
        }

        // 可选：只允许已审核通过的账户（state = 1）
        if (isset($account['state']) && intval($account['state']) !== 1) {
            return $this->appError('提现账户未审核通过，暂不能提现', 400);
        }

 
        //如果有未处理提现 
        $sql = "SELECT * FROM caipiao_withdraw WHERE uid = " . intval($userId) . " AND state = 0";
        $result = $GLOBALS['db']->getRow($sql);
        if ($result) {
            return $this->appError('您有尚未处理的提现申请，请等待审核', 400);
        }

        // 事务：先扣减 edc_point，再写入提现申请，避免无限提款
        $GLOBALS['db']->query("START TRANSACTION");
        try {
            // 锁定会员记录（行锁）
            $lockSql = "SELECT id, username, edc_point, parentid, proxy, isnb FROM caipiao_member WHERE id = " . intval($userId) . " LIMIT 1 FOR UPDATE";
            $lockedUser = $GLOBALS['db']->getRow($lockSql);
            if (!$lockedUser) {
                $GLOBALS['db']->query("ROLLBACK");
                return $this->appError('用户不存在', 404);
            }

            $currentBalance = floatval(isset($lockedUser['edc_point']) ? $lockedUser['edc_point'] : 0);
            if ($currentBalance < $amount) {
                $GLOBALS['db']->query("ROLLBACK");
                return $this->appError('EDC积分余额不足', 400);
            }

            // 扣减 EDC 积分
            $deductSql = "UPDATE caipiao_member SET edc_point = edc_point - " . floatval($amount) . " WHERE id = " . intval($userId) . " AND edc_point >= " . floatval($amount);
            $deductResult = $GLOBALS['db']->query($deductSql);
            if (!$deductResult || $GLOBALS['db']->affected_rows() == 0) {
                $GLOBALS['db']->query("ROLLBACK");
                return $this->appError('EDC积分扣减失败， 余额不足', 400);
            }

            $newBalance = $currentBalance - $amount;

            // 生成提现流水号（对应 trano 字段）
            $trano = 'T' . date('YmdHis') . $userId . rand(1000, 9999);

            // 后台过了后，才插入  // 插入 EDC 积分变动记录（type=20 提现积分）
            // $edcRecordData = array(
            //     'user_id' => intval($userId),
            //     'username' => $GLOBALS['db']->escape_string(isset($lockedUser['username']) ? $lockedUser['username'] : ''),
            //     'amount' => $amount,
            //     'type' => 20,
            //     'create_time' => date('Y-m-d H:i:s'),
            // );
            // $edcRecordId = $GLOBALS['db']->insert('edc_point_record', $edcRecordData);
            // if (!$edcRecordId) {
            //     $GLOBALS['db']->query("ROLLBACK");
            //     return $this->appError('提现申请提交失败，请稍后重试', 500);
            // }

            // 组装提现记录数据，插入到 caipiao_withdraw 表（按实际表结构）
            $withdrawData = array(
                'uid'             => intval($userId),
                'username'        => $GLOBALS['db']->escape_string(isset($lockedUser['username']) ? $lockedUser['username'] : ''),
                'parentid'        => intval(isset($lockedUser['parentid']) ? $lockedUser['parentid'] : 0),
                'proxy'           => isset($lockedUser['proxy']) ? $GLOBALS['db']->escape_string($lockedUser['proxy']) : '0',
                'usergroup'       =>  '',
                'trano'           => $trano,
                'amount'          => $amount,
                'actualamount'    => $amount, // 实到金额，暂时等于申请金额
                'oldaccountmoney' => $currentBalance,
                'newaccountmoney' => $newBalance,
                'fee'             => 0.00, // 手续费后续可根据配置计算
                'accountname'     => $GLOBALS['db']->escape_string(isset($account['accountname']) ? $account['accountname'] : ''),
                'bankname'        => $GLOBALS['db']->escape_string(isset($account['bankname']) ? $account['bankname'] : ''),
                'bankbranch'      => $GLOBALS['db']->escape_string(isset($account['bankbranch']) ? $account['bankbranch'] : ''),
                'banknumber'      => $GLOBALS['db']->escape_string(isset($account['banknumber']) ? $account['banknumber'] : ''),
                'remark'          => '',
                'oddtime'         => time(),
                'state'           => 0,            // 0 未审核
                'stateadmin'      => '',
                'payset_id'       => -1,           // -1 未出款
                'isnb'            => intval(isset($lockedUser['isnb']) ? $lockedUser['isnb'] : 0),
                'remark1'         => '',
                'remark2'         => '',
                'is_withdraw'     => 1,            // 标记为提现相关
                'type'            => 102,          // 102 提现类型，根据现有类型约定
                'typename'        => '用户提现',
                'update_time'     => time(),
                'number'          => 0,
                'created_at'      => date('Y-m-d H:i:s')
            );

            $insertId = $GLOBALS['db']->insert('caipiao_withdraw', $withdrawData);
            if (!$insertId) {
                $GLOBALS['db']->query("ROLLBACK");
                return $this->appError('提现申请提交失败，请稍后重试', 500);
            }

            $GLOBALS['db']->query("COMMIT");

            return $this->appSuccess([
                'id'           => $insertId,
                'trano'        => $trano,
                'amount'       => $amount,
                'state'        => 0,
                'edc_point'    => $newBalance,
                'old_edc_point'=> $currentBalance,
            ], '提现申请提交成功，等待审核');
        } catch (\Exception $e) {
            $GLOBALS['db']->query("ROLLBACK");
            return $this->appError('提现申请提交失败：' . $e->getMessage(), 500);
        }
    }

    //显示 edc积分记录（分页/筛选）
    public function edcpointrecordAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $pageSize = isset($_GET['pageSize']) ? intval($_GET['pageSize']) : 20;
        if ($page < 1) $page = 1;
        if ($pageSize < 1) $pageSize = 20;
        if ($pageSize > 100) $pageSize = 100;
        $offset = ($page - 1) * $pageSize;

        $where = " WHERE user_id = " . intval($userId) . " ";
 
        // type 筛选：支持单值或逗号分隔（如 1,3）
        if (isset($_GET['type']) && $_GET['type'] !== '' && $_GET['type'] !== null) {
            $typeRaw = (string)$_GET['type'];
            if (strpos($typeRaw, ',') !== false) {
                $parts = explode(',', $typeRaw);
                $types = [];
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($p === '') continue;
                    $types[] = intval($p);
                }
                $types = array_values(array_unique($types));
                if (!empty($types)) {
                    $where .= " AND type IN (" . implode(',', $types) . ") ";
                }
            } else {
                $where .= " AND type = " . intval($typeRaw) . " ";
            }
        }

        // 时间筛选：startDate/endDate（YYYY-MM-DD 或 YYYY-MM-DD HH:mm:ss）
        if (!empty($_GET['startDate'])) {
            $start = $GLOBALS['db']->escape_string($_GET['startDate']);
            if (strlen($start) === 10) $start .= " 00:00:00";
            $where .= " AND create_time >= '" . $start . "' ";
        }
        if (!empty($_GET['endDate'])) {
            $end = $GLOBALS['db']->escape_string($_GET['endDate']);
            if (strlen($end) === 10) $end .= " 23:59:59";
            $where .= " AND create_time <= '" . $end . "' ";
        }

        $totalRow = $GLOBALS['db']->getRow("SELECT COUNT(1) AS cnt FROM edc_point_record " . $where);
        $total = intval($totalRow ? $totalRow['cnt'] : 0);

        $sql = "SELECT id,user_id,username,amount,type,create_time
                FROM edc_point_record
                " . $where . "
                ORDER BY id DESC
                LIMIT " . intval($offset) . ", " . intval($pageSize);
        $list = $GLOBALS['db']->getAll($sql);
        if (!$list) $list = [];

        return $this->appSuccess([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    //显示 理赔记录
    public function claimrecordAction()
    {
        $userId = $this->requireUserId();
        if (!$userId) {
            return false;
        }
        $user = user::getItemById($userId);
        if (!$user) {
            return $this->appError('用户不存在', 404);
        }
        $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $pageSize = isset($_GET['pageSize']) ? intval($_GET['pageSize']) : 20;
        if ($page < 1) $page = 1;
        if ($pageSize < 1) $pageSize = 20;
        if ($pageSize > 100) $pageSize = 100;
        $offset = ($page - 1) * $pageSize;
        $where = " WHERE user_id = " . intval($userId) . " ";
        
        $totalRow = $GLOBALS['db']->getRow("SELECT COUNT(1) AS cnt FROM order_claims_record " . $where);
        $total = intval($totalRow ? $totalRow['cnt'] : 0);

        $sql = "SELECT * FROM order_claims_record " . $where . " ORDER BY id DESC LIMIT " . intval($offset) . ", " . intval($pageSize);
        $list = $GLOBALS['db']->getAll($sql);
        if (!$list) $list = [];
        
        // claims_text 可能包含换行符：为避免前端一行展示时换行/撑高，统一压成单行文本
        foreach ($list as &$row) {
            if (isset($row['claims_text']) && $row['claims_text'] !== null) {
                $text = (string)$row['claims_text'];
                $text = str_replace(["\r\n", "\r", "\n","\\n"], " ", $text);
                // 压缩多余空白
                $text = preg_replace('/\s+/u', ' ', $text);
                $row['claims_text'] = trim($text);
            }
        }
        unset($row);

        return $this->appSuccess([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }
}