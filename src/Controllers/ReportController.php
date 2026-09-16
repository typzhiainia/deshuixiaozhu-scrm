<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Database;

/**
 * 统计报表
 */
class ReportController extends Controller
{
    public function index(): void
    {
        Acl::authorize('report.view');

        $filters = $this->buildFilters();
        $range   = $this->range($filters);

        // 总体指标
        $statusSummary = Customer::statusSummary($filters);
        $total = array_sum($statusSummary);

        $createdInRange = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE created_at >= ? AND created_at <= ?',
            [$range['from'] . ' 00:00:00', $range['to'] . ' 23:59:59'],
            0
        );

        $dealCount    = $statusSummary['deal'] ?? 0;
        $invalidCount = $statusSummary['invalid'] ?? 0;
        $poolCount    = $statusSummary['pool'] ?? 0;
        $conversion   = $total > 0 ? round($dealCount / $total * 100, 1) : 0.0;
        $invalidRate  = $total > 0 ? round($invalidCount / $total * 100, 1) : 0.0;

        // 跟进统计
        $followFilters = [
            'date_from' => $range['from'],
            'date_to'   => $range['to'],
        ];
        if (!empty($filters['assigned_to'])) {
            $followFilters['user_id'] = (int) $filters['assigned_to'];
        }
        if (!empty($filters['department_id'])) {
            $followFilters['department_id'] = (int) $filters['department_id'];
        }

        $followTotal = FollowUp::countInRange($followFilters);
        $followByType = FollowUp::groupCount('follow_type', $followFilters);
        $followByUser = FollowUp::groupCount('user_id', $followFilters);
        $followByIntent = FollowUp::groupCount('intent', $followFilters);
        $followByStatus = FollowUp::groupCount('status_after', $followFilters);

        $performance = Customer::performanceByUser($filters);
        $trend       = Customer::dailyTrend($filters, $range['from'], $range['to']);

        // 未跟进预警
        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalledList = Customer::stalledList($stalledDays, 20);

        $this->view('reports.index', [
            'title'         => '统计报表',
            'filters'       => $filters,
            'range'         => $range,
            'total'         => $total,
            'createdInRange' => $createdInRange,
            'statusSummary' => $statusSummary,
            'dealCount'     => $dealCount,
            'invalidCount'  => $invalidCount,
            'poolCount'     => $poolCount,
            'conversion'    => $conversion,
            'invalidRate'   => $invalidRate,
            'sourceStats'   => Customer::groupCount('source', $filters),
            'intentStats'   => Customer::groupCount('intent', $filters),
            'priorityStats' => Customer::groupCount('priority', $filters),
            'regionStats'   => Customer::groupCount('region', $filters),
            'performance'   => $performance,
            'trend'         => $trend,
            'followTotal'   => $followTotal,
            'followByType'  => $followByType,
            'followByUser'  => $followByUser,
            'followByIntent' => $followByIntent,
            'followByStatus' => $followByStatus,
            'stalledList'   => $stalledList,
            'stalledDays'   => $stalledDays,
            'users'         => Acl::assignableUsers(),
            'departments'   => Department::options(),
            'channels'      => config('business.channels', []),
            'statuses'      => config('business.statuses', []),
            'intents'       => config('business.intents', []),
        ]);
    }

    /**
     * 导出业绩报表
     */
    public function export(): void
    {
        Acl::authorize('customer.export');

        $filters = $this->buildFilters();
        $range   = $this->range($filters);
        $performance = Customer::performanceByUser($filters);

        $rows = [];
        foreach ($performance as $row) {
            $total = (int) $row['total'];
            $deal  = (int) $row['deal_count'];
            $rows[] = [
                $row['real_name'],
                $row['department_name'],
                $total,
                $deal,
                (int) $row['intent_count'],
                (int) $row['invalid_count'],
                (int) $row['pending_count'],
                $total > 0 ? round($deal / $total * 100, 1) . '%' : '0%',
            ];
        }

        ActivityLog::operation('统计报表', '导出报表', '导出业绩报表（' . $range['from'] . ' ~ ' . $range['to'] . '）');

        csv_download('员工业绩报表_' . date('YmdHis') . '.csv', [
            '员工', '部门', '客资总数', '成交数', '意向数', '无效数', '待跟进', '成交率',
        ], $rows);
    }

    private function buildFilters(): array
    {
        $filters = $this->filters(['assigned_to', 'department_id', 'source', 'intent', 'priority', 'status', 'created_from', 'created_to', 'region']);
        return $filters;
    }

    private function range(array $filters): array
    {
        $from = $filters['created_from'] ?? date('Y-m-01');
        $to   = $filters['created_to'] ?? today();
        if (strtotime($from) === false) {
            $from = date('Y-m-01');
        }
        if (strtotime($to) === false || strtotime($to) < strtotime($from)) {
            $to = today();
        }
        return ['from' => $from, 'to' => $to];
    }
}
