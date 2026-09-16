<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FollowUp;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerService;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\PhoneArea;
use App\Support\Validator;

class CustomerController extends Controller
{
    private const FILTER_KEYS = [
        'keyword', 'status', 'priority', 'source', 'intent', 'industry', 'region',
        'province', 'city',
        'assigned_to', 'department_id', 'created_from', 'created_to',
        'follow_from', 'follow_to', 'next_from', 'next_to', 'scope', 'sort', 'stalled_days',
    ];

    /**
     * 客资列表（多条件筛选 + 分页）
     */
    public function index(): void
    {
        Acl::authorize('customer.view');

        $filters = $this->filters(self::FILTER_KEYS);
        if (isset($filters['scope']) && !in_array($filters['scope'], ['default', 'mine', 'pool', 'stalled'], true)) {
            unset($filters['scope']);
        }

        $result = Customer::paginate($filters, $this->page(), $this->perPage());

        $summaryFilters = $filters;
        unset($summaryFilters['status']);
        $statusSummary = Customer::statusSummary($summaryFilters);

        // 归属地统计：排除省份 / 城市自身，这样选中某个地区后，
        // 其他地区及其数量仍然可见，方便横向切换与对比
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

        $this->view('customers.index', $this->commonData() + [
            'title'         => '客资管理',
            'items'         => $result['items'],
            'total'         => $result['total'],
            'page'          => $result['page'],
            'pages'         => $result['pages'],
            'filters'       => $filters,
            'statusSummary' => $statusSummary,
            'perPage'       => $this->perPage(),
            'provinceStats' => $provinceStats,
            'cityStats'     => $cityStats,
            'areaIdentified' => array_sum($provinceStats),
        ]);
    }

    public function create(): void
    {
        Acl::authorize('customer.create');

        $this->view('customers.form', $this->commonData() + [
            'title'    => '录入客资',
            'customer' => null,
            'errors'   => take_errors(),
        ]);
    }

    public function store(): void
    {
        Acl::authorize('customer.create');

        [$data, $errors] = $this->validateCustomer();

        if ($errors) {
            $this->redirectWithErrors('/customers/create', $errors, $data);
        }
        if (!Acl::can('customer.assign')) {
            $data['assigned_to'] = Auth::id();
        }

        $id = CustomerService::create($data);
        flash('success', '客资录入成功' . ($data['assigned_to'] ? '，已分配给指定员工' : '，已进入公海池'));

        redirect('/customers/' . $id);
    }

    public function show(string $id): void
    {
        Acl::authorize('customer.view');
        $customer = $this->findOrFail((int) $id);

        $this->view('customers.show', $this->commonData() + [
            'title'       => '客资详情 · ' . $customer['name'],
            'customer'    => $customer,
            'followups'   => FollowUp::listByCustomer((int) $customer['id'], 200),
            'logs'        => ActivityLog::customerLogs((int) $customer['id'], 100),
            'nextStatuses' => CustomerService::nextStatuses((string) $customer['status']),
        ]);
    }

    public function edit(string $id): void
    {
        $customer = $this->findOrFail((int) $id);
        if (!Acl::canEditCustomer($customer)) {
            abort(403, '您没有编辑该客资的权限。');
        }

        $this->view('customers.form', $this->commonData() + [
            'title'    => '编辑客资 · ' . $customer['name'],
            'customer' => $customer,
            'errors'   => take_errors(),
        ]);
    }

    public function update(string $id): void
    {
        $customerId = (int) $id;
        $customer = $this->findOrFail($customerId);
        if (!Acl::canEditCustomer($customer)) {
            abort(403, '您没有编辑该客资的权限。');
        }

        [$data, $errors] = $this->validateCustomer();
        if ($errors) {
            $this->redirectWithErrors('/customers/' . $customerId . '/edit', $errors, $data);
        }

        // 无分配权限的员工不能修改客资归属
        if (!Acl::can('customer.assign')) {
            unset($data['assigned_to']);
        } else {
            $newOwner = !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;
            $oldOwner = $customer['assigned_to'] !== null ? (int) $customer['assigned_to'] : null;
            if ($newOwner !== $oldOwner) {
                unset($data['assigned_to']);
                flash('info', '客资归属请在详情页通过「分配 / 转交」操作变更');
            }
        }

        // 状态调整走流转规则校验
        $newStatus = $data['status'] ?? null;
        unset($data['status']);

        // 手机号可能被改动，归属地随之重算后再入库
        $data = Customer::attachPhoneArea($data);
        Customer::updateById($customerId, $data);
        ActivityLog::customerLog($customerId, 'update', ['reason' => '编辑客户资料']);
        ActivityLog::operation('客户管理', '编辑客资', '编辑客资 #' . $customerId, 'customer', $customerId);

        if ($newStatus !== null && $newStatus !== (string) $customer['status']) {
            try {
                CustomerService::changeStatus($customerId, (string) $newStatus, '编辑客资时调整状态');
            } catch (\RuntimeException $e) {
                flash('error', '资料已保存，但状态调整失败：' . $e->getMessage());
                redirect('/customers/' . $customerId);
            }
        }

        flash('success', '客资信息已更新');
        redirect('/customers/' . $customerId);
    }

    public function destroy(string $id): void
    {
        Acl::authorize('customer.delete');
        $customerId = (int) $id;
        $customer = $this->findOrFail($customerId);

        FollowUp::deleteByCustomer($customerId);
        Database::delete('customer_logs', 'customer_id = ?', [$customerId]);
        Customer::deleteById($customerId);
        ActivityLog::operation('客户管理', '删除客资', '删除客资 #' . $customerId . '（' . $customer['name'] . '）', 'customer', $customerId);

        flash('success', '客资已删除');
        redirect('/customers');
    }

    // ------------------------------------------------------------------
    //  业务动作
    // ------------------------------------------------------------------

    public function assign(string $id): void
    {
        $customerId = (int) $id;
        $this->findOrFail($customerId);

        $this->attempt(function () use ($customerId) {
            CustomerService::assign(
                $customerId,
                (int) input('assigned_to', 0),
                (string) input('reason', '')
            );
        }, '客资分配成功', '/customers/' . $customerId);
    }

    public function recycle(string $id): void
    {
        $customerId = (int) $id;
        $this->findOrFail($customerId);

        // 回收后客资已离开当前数据范围，跳转至公海池
        $this->attempt(function () use ($customerId) {
            CustomerService::recycle($customerId, (string) input('reason', ''));
        }, '客资已回收至公海池', '/pool');
    }

    public function claim(string $id): void
    {
        $customerId = (int) $id;

        $this->attempt(function () use ($customerId) {
            CustomerService::claim($customerId);
        }, '领取成功，该客资已归入您名下，请及时跟进', '/customers/' . $customerId, [], '/pool');
    }

    public function status(string $id): void
    {
        $customerId = (int) $id;
        $this->findOrFail($customerId);

        $target = (string) input('status', '');
        // 流转到公海池后，客资已离开当前数据范围，跳转至公海池
        $toPool = $target === 'pool';

        $this->attempt(
            function () use ($customerId, $target) {
                CustomerService::changeStatus($customerId, $target, (string) input('remark', ''));
            },
            $toPool ? '客资已流转至公海池' : '客户状态已更新',
            $toPool ? '/pool' : '/customers/' . $customerId,
            [],
            '/customers/' . $customerId   // 流转失败时留在详情页，便于修正
        );
    }

    public function priority(string $id): void
    {
        $customerId = (int) $id;
        $this->findOrFail($customerId);

        $this->attempt(function () use ($customerId) {
            CustomerService::changePriority($customerId, (string) input('priority', ''));
        }, '优先级已调整', '/customers/' . $customerId);
    }

    public function storeFollowUp(string $id): void
    {
        $customerId = (int) $id;
        $this->findOrFail($customerId);

        $data = [
            'follow_at'      => (string) input('follow_at', now()),
            'follow_type'    => (string) input('follow_type', ''),
            'status_after'   => (string) input('status_after', ''),
            'intent'         => (string) input('intent', ''),
            'source'         => (string) input('source', ''),
            'content'        => (string) input('content', ''),
            'next_follow_at' => (string) input('next_follow_at', ''),
        ];

        $validator = Validator::make($data)
            ->required('content', '跟进备注')
            ->length('content', '跟进备注', 2, 2000)
            ->in('follow_type', '跟进方式', array_merge([''], (array) config('business.follow_types', [])))
            ->in('intent', '客户意向', array_merge([''], array_keys((array) config('business.intents', []))));

        if ($validator->fails()) {
            $this->redirectWithErrors('/customers/' . $customerId, $validator->errors(), $data);
        }

        $this->attempt(function () use ($customerId, $data) {
            CustomerService::addFollowUp($customerId, $data);
        }, '跟进记录已保存', '/customers/' . $customerId);
    }

    // ------------------------------------------------------------------
    //  导出
    // ------------------------------------------------------------------

    public function export(): void
    {
        Acl::authorize('customer.export');

        $filters = $this->filters(self::FILTER_KEYS);
        $rows = Customer::allForExport($filters, true, 5000);

        $statuses = config('business.statuses', []);
        $priorities = config('business.priorities', []);
        $intents = config('business.intents', []);

        $data = [];
        foreach ($rows as $row) {
            $area = PhoneArea::compose(
                $row['phone_province'] ?? null,
                $row['phone_city'] ?? null
            );
            $data[] = [
                $row['id'],
                $row['name'],
                $row['phone'],
                $area ?? '未识别',
                PhoneArea::carrier($row['phone']) ?? '',
                $row['company'],
                $row['source'],
                $statuses[$row['status']]['label'] ?? $row['status'],
                $priorities[$row['priority']]['label'] ?? $row['priority'],
                $intents[$row['intent']]['label'] ?? $row['intent'],
                $row['owner_name'] ?? '公海池',
                $row['department_name'],
                $row['follow_count'],
                $row['last_follow_at'],
                $row['next_follow_at'],
                $row['created_at'],
                $row['remark'],
            ];
        }

        ActivityLog::operation('客户管理', '导出客资', '导出 ' . count($data) . ' 条客资数据');

        csv_download('客资数据_' . date('YmdHis') . '.csv', [
            'ID', '客户姓名', '联系电话', '号码归属地', '运营商', '公司', '渠道来源', '客户状态',
            '优先级', '客户意向', '跟进人', '所属部门', '跟进次数', '最近跟进', '下次跟进',
            '录入时间', '备注',
        ], $data);
    }

    // ------------------------------------------------------------------
    //  内部方法
    // ------------------------------------------------------------------

    private function commonData(): array
    {
        return [
            'options' => [
                'statuses'    => config('business.statuses', []),
                'priorities'  => config('business.priorities', []),
                'channels'    => config('business.channels', []),
                'intents'     => config('business.intents', []),
                'industries'  => config('business.industries', []),
                'regions'     => config('business.regions', []),
                'followTypes' => config('business.follow_types', []),
            ],
            'users'       => Acl::assignableUsers(),
            'departments' => Department::options(),
            'roles'       => Role::options(),
            'scopeLabel'  => Acl::scopeLabel(),
        ];
    }

    /**
     * 查找客资并校验数据范围
     */
    private function findOrFail(int $id): array
    {
        $customer = Customer::findDetail($id);
        if (!$customer) {
            abort(404, '客资不存在或已被删除。');
        }
        if (!Acl::canAccessCustomer($customer)) {
            abort(403, '该客资不在您的数据权限范围内。');
        }
        return $customer;
    }

    /**
     * 表单校验
     *
     * @return array{0:array,1:array} [数据, 错误]
     */
    private function validateCustomer(): array
    {
        $data = [
            'name'           => (string) input('name', ''),
            'contact'        => (string) input('contact', ''),
            'phone'          => (string) input('phone', ''),
            'wechat'         => (string) input('wechat', ''),
            'email'          => (string) input('email', ''),
            'company'        => (string) input('company', ''),
            'industry'       => (string) input('industry', ''),
            'region'         => (string) input('region', ''),
            'source'         => (string) input('source', ''),
            'intent'         => (string) input('intent', ''),
            'status'         => (string) input('status', ''),
            'priority'       => (string) input('priority', 'medium'),
            'assigned_to'    => (string) input('assigned_to', ''),
            'next_follow_at' => (string) input('next_follow_at', ''),
            'remark'         => (string) input('remark', ''),
        ];

        $validator = Validator::make($data)
            ->required('name', '客户姓名')
            ->length('name', '客户姓名', 1, 60)
            ->phone('phone', '联系电话')
            ->email('email', '邮箱')
            ->in('priority', '优先级', array_keys((array) config('business.priorities', [])))
            ->in('intent', '客户意向', array_merge([''], array_keys((array) config('business.intents', []))))
            ->in('status', '客户状态', array_merge([''], array_keys((array) config('business.statuses', []))))
            ->in('source', '渠道来源', array_merge([''], (array) config('business.channels', [])));

        if ($validator->fails()) {
            return [$data, $validator->errors()];
        }

        $data['name']    = trim($data['name']);
        $data['contact'] = $data['contact'] !== '' ? $data['contact'] : $data['name'];
        $data['assigned_to'] = $data['assigned_to'] !== '' ? (int) $data['assigned_to'] : null;

        foreach (['contact', 'phone', 'wechat', 'email', 'company', 'industry', 'region', 'source', 'intent', 'remark'] as $nullable) {
            if ($data[$nullable] === '') {
                $data[$nullable] = null;
            }
        }
        if ($data['status'] === '') {
            unset($data['status']);
        }
        if ($data['next_follow_at'] === '') {
            $data['next_follow_at'] = null;
        }

        return [$data, []];
    }
}
