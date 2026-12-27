<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Product;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 合同管理控制器
 */
class ContractController extends Controller
{
    public function index(): void
    {
        Acl::authorize('contract.view');

        $filters = [
            'keyword'     => trim((string) query_param('keyword', '')),
            'status'      => (string) query_param('status', ''),
            'customer_id' => (string) query_param('customer_id', ''),
            'expiring'    => (string) query_param('expiring', ''),
        ];
        $page = $this->page();
        $result = Contract::paginate($filters, $page, 20);

        $this->view('contracts.index', [
            'title'     => '合同管理',
            'items'     => $result['items'],
            'total'     => $result['total'],
            'page'      => $result['page'],
            'pages'     => $result['pages'],
            'filters'   => $filters,
            'summary'   => Contract::summary(),
            'canManage' => Acl::can('contract.manage'),
        ]);
    }

    public function create(): void
    {
        Acl::authorize('contract.manage');
        $customerId = (int) query_param('customer_id', 0);
        $customers = Customer::paginate([], 1, 200)['items'];

        $this->view('contracts.form', [
            'title'      => '新建合同',
            'contract'   => [
                'contract_no' => Contract::generateNo(),
                'customer_id' => $customerId ?: null,
                'status'      => 'active',
                'sign_date'   => date('Y-m-d'),
                'start_date'  => date('Y-m-d'),
                'end_date'    => date('Y-m-d', strtotime('+1 year')),
            ],
            'items'      => [],
            'products'   => Product::activeList(),
            'customers'  => $customers,
            'errors'     => take_errors(),
        ]);
    }

    public function store(): void
    {
        Acl::authorize('contract.manage');
        [$data, $items, $errors] = $this->validate();
        if ($errors) {
            $this->redirectWithErrors('/contracts/create', $errors, $data);
        }

        $cid = Database::transaction(static function () use ($data, $items): int {
            $now = now();
            $id = Contract::insert($data + [
                'owner_id'   => (int) Auth::id(),
                'created_by' => (int) Auth::id(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($items) {
                $sum = Contract::replaceItems($id, $items);
                if ($sum > 0 && $data['total_amount'] <= 0) {
                    Contract::updateById($id, ['total_amount' => $sum]);
                }
            }
            return $id;
        });

        ActivityLog::operation('合同管理', '新建合同', '新建合同 #' . $cid . '（' . $data['title'] . '）', 'contract', $cid);
        flash('success', '合同已创建');
        redirect('/contracts/' . $cid);
    }

    public function show(string $id): void
    {
        Acl::authorize('contract.view');
        $contract = Contract::findDetail((int) $id);
        if (!$contract) {
            abort(404, '合同不存在');
        }
        if (!Contract::canAccess($contract)) {
            abort(403, '您没有权限查看该合同');
        }
        $this->view('contracts.show', [
            'title'     => '合同详情 · ' . $contract['title'],
            'contract'  => $contract,
            'items'     => Contract::items((int) $contract['id']),
            'canManage' => Acl::can('contract.manage'),
        ]);
    }

    public function edit(string $id): void
    {
        Acl::authorize('contract.manage');
        $contract = Contract::findDetail((int) $id);
        if (!$contract) {
            abort(404, '合同不存在');
        }
        if (!Contract::canAccess($contract)) {
            abort(403, '您没有权限编辑该合同');
        }
        $this->view('contracts.form', [
            'title'     => '编辑合同 · ' . $contract['title'],
            'contract'  => $contract,
            'items'     => Contract::items((int) $contract['id']),
            'products'  => Product::activeList(),
            'customers' => Customer::paginate([], 1, 200)['items'],
            'errors'    => take_errors(),
        ]);
    }

    public function update(string $id): void
    {
        Acl::authorize('contract.manage');
        $cid = (int) $id;
        $contract = Contract::find($cid);
        if (!$contract) {
            abort(404, '合同不存在');
        }
        if (!Contract::canAccess($contract)) {
            abort(403, '您没有权限编辑该合同');
        }
        [$data, $items, $errors] = $this->validate($cid);
        if ($errors) {
            $this->redirectWithErrors('/contracts/' . $cid . '/edit', $errors, $data);
        }

        Database::transaction(static function () use ($cid, $data, $items): void {
            $sum = Contract::replaceItems($cid, $items);
            if ($sum > 0 && $data['total_amount'] <= 0) {
                $data['total_amount'] = $sum;
            }
            Contract::updateById($cid, $data);
        });

        ActivityLog::operation('合同管理', '编辑合同', '编辑合同 #' . $cid . '（' . $data['title'] . '）', 'contract', $cid);
        flash('success', '合同已更新');
        redirect('/contracts/' . $cid);
    }

    public function recordPayment(string $id): void
    {
        Acl::authorize('contract.manage');
        $cid = (int) $id;
        $contract = Contract::find($cid);
        if (!$contract) {
            abort(404, '合同不存在');
        }
        if (!Contract::canAccess($contract)) {
            abort(403, '您没有权限登记该合同回款');
        }
        $add = round((float) input('amount', 0), 2);
        if ($add <= 0) {
            flash('error', '回款金额必须大于 0');
            redirect('/contracts/' . $cid);
        }
        $newPaid = round((float) $contract['paid_amount'] + $add, 2);
        $upd = ['paid_amount' => $newPaid];
        if ($newPaid >= (float) $contract['total_amount'] && (float) $contract['total_amount'] > 0 && $contract['status'] === 'active') {
            $upd['status'] = 'completed';
        }
        Contract::updateById($cid, $upd);
        ActivityLog::operation('合同管理', '登记回款', '合同 #' . $cid . ' 回款 ¥' . $add, 'contract', $cid);
        flash('success', '已登记回款 ¥' . number_format($add, 2));
        redirect('/contracts/' . $cid);
    }

    public function destroy(string $id): void
    {
        Acl::authorize('contract.manage');
        $cid = (int) $id;
        $contract = Contract::find($cid);
        if (!$contract) {
            abort(404, '合同不存在');
        }
        if (!Contract::canAccess($contract)) {
            abort(403, '您没有权限删除该合同');
        }
        Database::transaction(static function () use ($cid): void {
            Database::delete('contract_items', 'contract_id = ?', [$cid]);
            Contract::deleteById($cid);
        });
        ActivityLog::operation('合同管理', '删除合同', '删除合同 #' . $cid . '（' . $contract['title'] . '）', 'contract', $cid);
        flash('success', '合同已删除');
        redirect('/contracts');
    }

    private function validate(?int $exceptId = null): array
    {
        $title = trim((string) input('title', ''));
        $no = trim((string) input('contract_no', '')) ?: Contract::generateNo();
        $status = (string) input('status', 'active');
        if (!array_key_exists($status, Contract::STATUS_LABELS)) {
            $status = 'draft';
        }

        $totalRaw = trim((string) input('total_amount', '0'));
        $paidRaw = trim((string) input('paid_amount', '0'));

        $data = [
            'contract_no'  => $no,
            'title'        => $title,
            'customer_id'  => (int) input('customer_id', 0) ?: null,
            'status'       => $status,
            'total_amount' => is_numeric($totalRaw) ? round(max(0, (float) $totalRaw), 2) : 0.0,
            'paid_amount'  => is_numeric($paidRaw) ? round(max(0, (float) $paidRaw), 2) : 0.0,
            'sign_date'    => trim((string) input('sign_date', '')) ?: null,
            'start_date'   => trim((string) input('start_date', '')) ?: null,
            'end_date'     => trim((string) input('end_date', '')) ?: null,
            'remark'       => trim((string) input('remark', '')) ?: null,
        ];

        $items = [];
        $pids = (array) ($_POST['item_product_id'] ?? []);
        $names = (array) ($_POST['item_product_name'] ?? []);
        $prices = (array) ($_POST['item_unit_price'] ?? []);
        $qtys = (array) ($_POST['item_quantity'] ?? []);
        $units = (array) ($_POST['item_unit'] ?? []);
        $n = max(count($names), count($pids));
        for ($i = 0; $i < $n; $i++) {
            $pid = (int) ($pids[$i] ?? 0);
            $pname = trim((string) ($names[$i] ?? ''));
            if ($pid > 0 && $pname === '') {
                $p = Product::find($pid);
                if ($p) {
                    $pname = (string) $p['name'];
                    if (!isset($prices[$i]) || $prices[$i] === '') {
                        $prices[$i] = $p['price'];
                    }
                    if (empty($units[$i])) {
                        $units[$i] = $p['unit'];
                    }
                }
            }
            if ($pname !== '') {
                $items[] = [
                    'product_id'   => $pid ?: null,
                    'product_name' => $pname,
                    'unit'         => trim((string) ($units[$i] ?? '套')) ?: '套',
                    'unit_price'   => (float) ($prices[$i] ?? 0),
                    'quantity'     => (float) ($qtys[$i] ?? 1),
                ];
            }
        }

        $errors = [];
        if ($title === '') {
            $errors['title'] = '请填写合同名称';
        }
        $dupSql = 'SELECT id FROM contracts WHERE contract_no = ?' . ($exceptId ? ' AND id <> ?' : '');
        $dupParams = $exceptId ? [$no, $exceptId] : [$no];
        if (Database::value($dupSql, $dupParams)) {
            $errors['contract_no'] = '合同编号已存在';
        }

        return [$data, $items, $errors];
    }
}
