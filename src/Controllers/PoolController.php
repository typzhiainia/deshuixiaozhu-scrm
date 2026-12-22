<?php

namespace App\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerService;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 公海池：未分配客资的集中管理与领取
 */
class PoolController extends Controller
{
    public function index(): void
    {
        Acl::authorize('customer.view');
        if (!Acl::canViewPool()) {
            abort(403, '您没有查看公海池的权限，客资请联系主管分配。');
        }

        $filters = $this->filters(['keyword', 'source', 'priority', 'intent', 'industry', 'region', 'created_from', 'created_to', 'sort']);
        $filters['scope'] = 'pool';

        $result = Customer::paginate($filters, $this->page(), $this->perPage(), false);

        $user = Auth::user();
        $limit = User::claimLimit($user);
        $claimed = User::claimedToday((int) $user['id']);

        $sourceStats = Customer::groupCount('source', ['scope' => 'pool'], 'total DESC');

        $this->view('pool.index', [
            'title'       => '公海池',
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'filters'     => $filters,
            'sourceStats' => $sourceStats,
            'claimLimit'  => $limit,
            'claimedToday' => $claimed,
            'options'     => [
                'priorities' => config('business.priorities', []),
                'channels'   => config('business.channels', []),
                'intents'    => config('business.intents', []),
                'industries' => config('business.industries', []),
                'regions'    => config('business.regions', []),
            ],
            'stalledDays' => (int) config('business.auto_recycle_days', 15),
        ]);
    }

    public function claim(string $id): void
    {
        $customerId = (int) $id;

        $this->attempt(function () use ($customerId) {
            CustomerService::claim($customerId);
        }, '领取成功，已归入您名下，请及时跟进', '/pool');
    }

    /**
     * 批量领取（按当前筛选条件取前 N 条）
     */
    public function claimBatch(): void
    {
        Acl::authorize('customer.claim');

        $count = min(20, max(1, (int) input('count', 5)));
        $filters = ['scope' => 'pool', 'priority' => (string) input('priority', '')];
        $filters = array_filter($filters, static function ($v) {
            return $v !== '' && $v !== null;
        });

        $items = Customer::paginate($filters, 1, $count, false)['items'];
        $success = 0;
        $failed  = 0;

        foreach ($items as $item) {
            try {
                CustomerService::claim((int) $item['id']);
                $success++;
            } catch (\RuntimeException $e) {
                $failed++;
            }
        }

        if ($success > 0) {
            flash('success', sprintf('批量领取完成：成功 %d 条%s', $success, $failed ? '，失败 ' . $failed . ' 条' : ''));
        } else {
            flash('error', '批量领取失败：' . ($failed ? '可能已超出今日领取上限或客资已被领取' : '暂无可领取的客资'));
        }
        redirect('/pool');
    }
}
