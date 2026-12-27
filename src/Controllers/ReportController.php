<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\PhoneArea;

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

        // 解析出的区间写回筛选条件：页面顶部标注的「统计区间」必须与下方所有数字
        // 同口径，否则会出现标题写着区间、数字却是全量的错位
        $filters['created_from'] = $range['from'];
        $filters['created_to']   = $range['to'];

        // 客资维度指标
        $statusSummary = Customer::statusSummary($filters);
        $total         = array_sum($statusSummary);
        $dealCount     = $statusSummary['deal'] ?? 0;
        $invalidCount  = $statusSummary['invalid'] ?? 0;
        $poolCount     = $statusSummary['pool'] ?? 0;
        $assignedCount = $total - $poolCount;
        $conversion    = $total > 0 ? round($dealCount / $total * 100, 1) : 0.0;
        $invalidRate   = $total > 0 ? round($invalidCount / $total * 100, 1) : 0.0;

        // 跟进维度：与客资维度共用一套口径
        //   部门   -> 客资归属部门（c.department_id）
        //   跟进人 -> 客资负责人（c.assigned_to）
        // 早前这里分别传的是「跟进人所属部门」和「跟进记录作者」，与客资统计不同源，
        // 一旦出现跨部门代跟，同一筛选条件下客资数与跟进数就会错位
        $followFilters = [
            'date_from' => $range['from'],
            'date_to'   => $range['to'],
        ];
        if (!empty($filters['assigned_to']) && $filters['assigned_to'] !== 'none') {
            $followFilters['owner_id'] = (int) $filters['assigned_to'];
        }
        if (!empty($filters['department_id'])) {
            $followFilters['department_id'] = (int) $filters['department_id'];
        }

        $followTotal    = FollowUp::countInRange($followFilters);
        $followByType   = FollowUp::groupCount('follow_type', $followFilters);
        $followByUser   = FollowUp::groupCount('user_id', $followFilters);
        $followByIntent = FollowUp::groupCount('intent', $followFilters);
        $followByStatus = FollowUp::groupCount('status_after', $followFilters);

        // 组织层级视角：先按部门汇总，再看部门内的员工明细
        $performance     = Customer::performanceByUser($filters);
        $departmentStats = Customer::departmentSummary($filters);

        $trend = Customer::dailyTrend($filters, $range['from'], $range['to']);

        // 区间过长时只展示最近 60 天，两个趋势图取同一窗口，避免口径不一致
        $trendNote = '';
        if (count($trend) > 60) {
            $trendNote = '查询区间共 ' . count($trend) . ' 天，趋势图仅展示最近 60 天，可缩小日期范围查看细节。';
            $trend = array_slice($trend, -60);
        }
        $dealTrend   = self::buildDealTrend($trend);
        $dealSummary = self::summarizeDealTrend($dealTrend);

        // 号码归属地分布：排除省份 / 城市自身，选中某地区后其他地区仍然可见
        $areaFilters = $filters;
        unset($areaFilters['province'], $areaFilters['city']);
        $areaBreakdown = Customer::areaBreakdown($areaFilters);
        $provinceStats = [];
        $cityStats     = [];
        foreach ($areaBreakdown as $row) {
            $provinceStats[$row['province']] = ($provinceStats[$row['province']] ?? 0) + $row['total'];
            if ($row['city'] !== '') {
                $cityStats[$row['province']][$row['city']] = $row['total'];
            }
        }
        arsort($provinceStats, SORT_NUMERIC);
        $areaIdentified = array_sum($provinceStats);

        // 未跟进预警
        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalledList = Customer::stalledList($stalledDays, 20);

        // 通话统计看板（电销通次、时长、有效率、质检预警）
        $callFilters = [];
        if (!empty($filters['created_from'])) {
            $callFilters['date_from'] = $filters['created_from'];
        }
        if (!empty($filters['created_to'])) {
            $callFilters['date_to'] = $filters['created_to'];
        }
        $callStats = \App\Models\CallRecording::callStats($callFilters);

        $this->view('reports.index', [
            'title'         => '统计报表',
            'extraScripts'  => [
                'ui-kit/vendor/chart.umd.min.js',
                'ui-kit/js/report-charts.js',
            ],
            'callStats'     => $callStats,
            'filters'       => $filters,
            'range'         => $range,
            'total'         => $total,
            'assignedCount' => $assignedCount,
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
            'provinceStats' => $provinceStats,
            'cityStats'     => $cityStats,
            'areaIdentified' => $areaIdentified,
            'performance'   => $performance,
            'departmentStats' => $departmentStats,
            'trend'         => $trend,
            'trendNote'     => $trendNote,
            'dealTrend'     => $dealTrend,
            'dealSummary'   => $dealSummary,
            'followTotal'   => $followTotal,
            'followByType'  => $followByType,
            'followByUser'  => $followByUser,
            'followByIntent' => $followByIntent,
            'followByStatus' => $followByStatus,
            'stalledList'   => $stalledList,
            'stalledDays'   => $stalledDays,
            'users'         => Acl::assignableUsers(),
            'userMap'       => User::nameMap(),
            'departments'   => Department::options(),
            'channels'      => config('business.channels', []),
            'statuses'      => config('business.statuses', []),
            'intents'       => config('business.intents', []),
            'areaOptions'   => PhoneArea::citiesByProvince(),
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

        // 与报表页保持同一口径（含区间），保证导出的数字和页面一致
        $filters['created_from'] = $range['from'];
        $filters['created_to']   = $range['to'];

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
                (float) $row['deal_amount'],
                (int) $row['intent_count'],
                (int) $row['invalid_count'],
                (int) $row['pending_count'],
                $total > 0 ? round($deal / $total * 100, 1) . '%' : '0%',
            ];
        }

        ActivityLog::operation('统计报表', '导出报表', '导出业绩报表（' . $range['from'] . ' ~ ' . $range['to'] . '）');

        csv_download('员工业绩报表_' . date('YmdHis') . '.csv', [
            '员工', '部门', '客资总数', '成交数', '成交金额', '意向数', '无效数', '待跟进', '成交率',
        ], $rows);
    }

    /**
     * 成交趋势：把按天的成交数补全为可用于图表与悬停提示的指标
     *
     * 成交口径与 dailyTrend 保持一致：当天跟进记录中状态变为「已成交」的客资数（按客户去重）。
     * 这里再算出环比、7 日移动平均、累计成交与当日成交占比，
     * 让悬停提示一次就能回答「这一天是什么水平、比前一天好还是差」。
     */
    private static function buildDealTrend(array $trend): array
    {
        $rows       = [];
        $cumulative = 0;
        $window     = [];
        $prevDeal   = null;
        $weekdays   = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'];

        foreach ($trend as $day) {
            $deal    = (int) $day['deal'];
            $created = (int) $day['created'];
            $ts      = strtotime((string) $day['date']);

            $cumulative += $deal;
            $window[]    = $deal;
            if (count($window) > 7) {
                array_shift($window);
            }

            $rows[] = [
                'date'       => (string) $day['date'],
                'label'      => date('n/j', $ts ?: time()),
                'weekday'    => $weekdays[(int) date('w', $ts ?: time())],
                'deal'       => $deal,
                'created'    => $created,
                'cumulative' => $cumulative,
                'delta'      => $prevDeal === null ? null : $deal - $prevDeal,
                'ratio'      => $created > 0 ? round($deal / $created * 100, 1) : null,
                'avg7'       => round(array_sum($window) / count($window), 2),
            ];
            $prevDeal = $deal;
        }

        return $rows;
    }

    /**
     * 成交趋势摘要：总量 / 日均 / 峰值 / 走势方向
     */
    private static function summarizeDealTrend(array $rows): array
    {
        $total    = 0;
        $peak     = 0;
        $peakDate = '';
        $upDays   = 0;
        $downDays = 0;

        foreach ($rows as $row) {
            $total += (int) $row['deal'];
            if ((int) $row['deal'] > $peak) {
                $peak     = (int) $row['deal'];
                $peakDate = (string) $row['date'];
            }
            if ($row['delta'] !== null && $row['delta'] > 0) {
                $upDays++;
            } elseif ($row['delta'] !== null && $row['delta'] < 0) {
                $downDays++;
            }
        }

        $days = count($rows);

        return [
            'days'      => $days,
            'total'     => $total,
            'average'   => $days > 0 ? round($total / $days, 1) : 0.0,
            'peak'      => $peak,
            'peak_date' => $peakDate,
            'up_days'   => $upDays,
            'down_days' => $downDays,
            'direction' => $upDays === $downDays ? 'flat' : ($upDays > $downDays ? 'up' : 'down'),
        ];
    }

    private function buildFilters(): array
    {
        return $this->filters([
            'assigned_to', 'department_id', 'source', 'intent', 'priority', 'status',
            'created_from', 'created_to', 'region', 'province', 'city',
        ]);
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
