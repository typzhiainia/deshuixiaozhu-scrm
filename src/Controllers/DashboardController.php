<?php

namespace App\Controllers;

use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

class DashboardController extends Controller
{
    public function index(): void
    {
        $scopeFilters = [];

        $statusSummary = Customer::statusSummary($scopeFilters);
        $total = array_sum($statusSummary);

        // 今日新增 / 本月新增
        $todayCreated = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE created_at >= ? AND created_at <= ?'
            . $this->rawScope(''),
            array_merge([today() . ' 00:00:00', today() . ' 23:59:59'], $this->scopeParams('')),
            0
        );

        $monthCreated = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE created_at >= ?'
            . $this->rawScope(''),
            array_merge([date('Y-m-01') . ' 00:00:00'], $this->scopeParams('')),
            0
        );

        // 待跟进：已到跟进时间
        $pendingFollow = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE assigned_to IS NOT NULL AND next_follow_at IS NOT NULL AND next_follow_at <= ?'
            . $this->rawScope(''),
            array_merge([now()], $this->scopeParams('')),
            0
        );

        // 超期未跟进
        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalled = Customer::stalledList($stalledDays, 10);

        // 公海池数量（受公海可见权限控制）
        $poolCount = Acl::canViewPool()
            ? (int) Database::value('SELECT COUNT(*) FROM customers WHERE assigned_to IS NULL', [], 0)
            : 0;

        // 成交金额（含数据范围），展示在「已成交」卡片上
        $dealAmount = (float) Database::value(
            "SELECT COALESCE(SUM(COALESCE(deal_amount, 0)), 0) FROM customers WHERE status = 'deal'" . $this->rawScope(''),
            $this->scopeParams(''),
            0
        );

        // 跟进统计
        $todayFollowUps = FollowUp::countInRange(['date_from' => today(), 'date_to' => today()]);
        $weekFollowUps  = FollowUp::countInRange([
            'date_from' => date('Y-m-d', strtotime('monday this week')),
            'date_to'   => today(),
        ]);
        $myTodayFollowUps = FollowUp::todayCount();

        // 待跟进列表
        $myPending = Customer::paginate([
            'scope'    => Acl::scope() === Acl::SCOPE_ALL ? 'default' : 'mine',
            'sort'     => 'next_asc',
            'next_to'  => today(),
        ], 1, 8)['items'];

        $recentFollowUps = FollowUp::recent(8);

        $sourceStats = Customer::groupCount('source', $scopeFilters, 'total DESC');
        $ownerStats  = User::loadStats();

        $this->view('dashboard.index', [
            'title'           => '工作台',
            'statusSummary'   => $statusSummary,
            'total'           => $total,
            'todayCreated'    => $todayCreated,
            'monthCreated'    => $monthCreated,
            'pendingFollow'   => $pendingFollow,
            'dealAmount'      => $dealAmount,
            'poolCount'       => $poolCount,
            'stalled'         => $stalled,
            'stalledDays'     => $stalledDays,
            'todayFollowUps'  => $todayFollowUps,
            'weekFollowUps'   => $weekFollowUps,
            'myTodayFollowUps' => $myTodayFollowUps,
            'myPending'       => $myPending,
            'recentFollowUps' => $recentFollowUps,
            'sourceStats'     => $sourceStats,
            'ownerStats'      => array_slice($ownerStats, 0, 6),
        ]);
    }

    /**
     * 追加数据范围条件（用于原生统计 SQL）
     */
    private function rawScope(string $alias): string
    {
        [$sql] = Acl::customerScope($alias === '' ? 'customers' : $alias);
        return $sql === '' ? '' : ' AND ' . $sql;
    }

    private function scopeParams(string $alias): array
    {
        [, $params] = Acl::customerScope($alias === '' ? 'customers' : $alias);
        return $params;
    }
}
