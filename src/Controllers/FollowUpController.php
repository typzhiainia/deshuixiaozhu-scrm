<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 跟进记录
 */
class FollowUpController extends Controller
{
    public function index(): void
    {
        Acl::authorize('followup.view');

        $filters = $this->filters([
            'keyword', 'user_id', 'department_id', 'follow_type', 'status_after',
            'intent', 'source', 'date_from', 'date_to', 'customer_id',
        ]);

        if (query_param('mine') === '1') {
            $filters['user_id'] = (int) Auth::id();
        }

        $result = FollowUp::paginate($filters, $this->page(), $this->perPage());

        $this->view('followups.index', [
            'title'       => '跟进记录',
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'filters'     => $filters,
            'users'       => Acl::assignableUsers(),
            // 姓名映射用全量员工表：$users 带数据范围，范围外的人会显示成「未知员工」
            'userMap'     => User::nameMap(),
            'departments' => Department::options(),
            'options'     => [
                'statuses'    => config('business.statuses', []),
                'intents'     => config('business.intents', []),
                'channels'    => config('business.channels', []),
                'followTypes' => config('business.follow_types', []),
            ],
            'typeStats'   => FollowUp::groupCount('follow_type', $filters),
            'userStats'   => FollowUp::groupCount('user_id', $filters),
            'statusStats' => FollowUp::groupCount('status_after', $filters),
            'intentStats' => FollowUp::groupCount('intent', $filters),
        ]);
    }

    public function destroy(string $id): void
    {
        Acl::authorize('followup.delete');

        $followId = (int) $id;
        $followUp = FollowUp::find($followId);
        if (!$followUp) {
            abort(404, '跟进记录不存在。');
        }

        $customerId = (int) $followUp['customer_id'];
        $customer = Customer::findDetail($customerId);
        if ($customer && !Acl::canAccessCustomer($customer)) {
            abort(403, '该跟进记录不在您的数据权限范围内。');
        }

        FollowUp::deleteById($followId);

        // 重算客户主表的跟进次数与最近跟进时间，保持汇总一致
        if ($customer) {
            $stats = Database::one(
                'SELECT COUNT(*) AS cnt, MAX(follow_at) AS last_at FROM followups WHERE customer_id = ?',
                [$customerId]
            );
            Customer::updateById($customerId, [
                'follow_count'   => (int) ($stats['cnt'] ?? 0),
                'last_follow_at' => $stats['last_at'] ?? null,
            ]);
        }

        ActivityLog::operation('跟进管理', '删除跟进记录', '删除跟进记录 #' . $followId, 'followup', $followId);

        flash('success', '跟进记录已删除');
        redirect('/followups');
    }
}
