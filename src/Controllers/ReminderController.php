<?php

namespace App\Controllers;

use App\Models\Customer;
use App\Support\Acl;

/**
 * 跟进提醒中心：今日待跟进 / 已逾期 / 回收预警
 *
 * 数据范围与客资列表一致（全部 / 本部门 / 本人），
 * 主管以上能看到团队数据，普通员工只看到自己名下。
 */
class ReminderController extends Controller
{
    public function index(): void
    {
        Acl::authorize('customer.view');

        $today = today();

        // 今日待跟进：计划跟进时间为今天
        $dueToday = Customer::paginate([
            'sort'      => 'next_asc',
            'next_from' => $today,
            'next_to'   => $today,
        ], 1, 100);

        // 已逾期：计划跟进时间在今天之前仍未完成
        $overdue = Customer::paginate([
            'sort'    => 'next_asc',
            'next_to' => date('Y-m-d', strtotime('-1 day')),
        ], 1, 100);

        // 回收预警：距离自动回收的剩余天数
        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalled = Customer::stalledList($stalledDays, 100);

        $this->view('reminders.index', [
            'title'        => '跟进提醒',
            'dueToday'     => $dueToday['items'],
            'dueTodayCount' => $dueToday['total'],
            'overdue'      => $overdue['items'],
            'overdueCount' => $overdue['total'],
            'stalled'      => $stalled,
            'stalledDays'  => $stalledDays,
        ]);
    }
}
