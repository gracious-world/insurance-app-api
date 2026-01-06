<?php

class DashboardController extends BaseApiController
{
    /**
     * GET /api/console 
     */
    public function consoleAction()
    {
        $adminId = $this->requireAdminId();
        if (!$adminId) {
            return false;
        }

        $userStats = users::memberCount();
        $rechargeStats = recharge::total_deposit('2');
        $withdrawStats = $this->getWithdrawStats();

        $data = [
            'totalUser' => (int) ($userStats['counts'] ?? 0),
            'totalRechargeAmount' => $this->formatAmount($rechargeStats['amounts'] ?? 0),
            'totalRechargeCount' => (int) ($rechargeStats['counts'] ?? 0),
            'totalWithdrawAmount' => $this->formatAmount($withdrawStats['amounts']),
            'totalWithdrawCount' => $withdrawStats['counts']
        ];
 
        return $this->success($data);
    }

    private function getWithdrawStats(): array
    {
        $sql = "SELECT COUNT(*) AS counts, IFNULL(SUM(CAST(amount AS DECIMAL(30,8))),0) AS amounts FROM withdraw_record WHERE status = 1";
        $row = $GLOBALS['db']->getRow($sql);
        if (!$row) {
            return ['counts' => 0, 'amounts' => 0];
        }
        return [
            'counts' => (int) ($row['counts'] ?? 0),
            'amounts' => $this->formatAmount($row['amounts'] ?? 0)
        ];
    }

    private function formatAmount($value): float
    {
        return round((float) $value, 2);
    }
}