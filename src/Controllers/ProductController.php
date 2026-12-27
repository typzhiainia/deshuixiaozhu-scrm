<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Support\Acl;
use App\Support\Auth;

/**
 * 产品管理控制器
 */
class ProductController extends Controller
{
    public function index(): void
    {
        Acl::authorize('product.view');

        $filters = [
            'keyword'  => trim((string) query_param('keyword', '')),
            'status'   => (string) query_param('status', ''),
            'category' => trim((string) query_param('category', '')),
        ];
        $page = $this->page();
        $result = Product::paginate($filters, $page, 20);

        $this->view('products.index', [
            'title'      => '产品管理',
            'items'      => $result['items'],
            'total'      => $result['total'],
            'page'       => $result['page'],
            'pages'      => $result['pages'],
            'filters'    => $filters,
            'categories' => Product::categories(),
            'canManage'  => Acl::can('product.manage'),
        ]);
    }

    public function create(): void
    {
        Acl::authorize('product.manage');
        $this->view('products.form', [
            'title'      => '新增产品',
            'product'    => null,
            'categories' => Product::categories(),
            'errors'     => take_errors(),
        ]);
    }

    public function store(): void
    {
        Acl::authorize('product.manage');
        [$data, $errors] = $this->validate();
        if ($errors) {
            $this->redirectWithErrors('/products/create', $errors, $data);
        }
        $now = now();
        $id = Product::insert($data + [
            'created_by' => (int) Auth::id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        ActivityLog::operation('产品管理', '新增产品', '新增产品 #' . $id . '（' . $data['name'] . '）', 'product', $id);
        flash('success', '产品已添加');
        redirect('/products');
    }

    public function edit(string $id): void
    {
        Acl::authorize('product.manage');
        $product = Product::find((int) $id);
        if (!$product) {
            abort(404, '产品不存在');
        }
        $this->view('products.form', [
            'title'      => '编辑产品',
            'product'    => $product,
            'categories' => Product::categories(),
            'errors'     => take_errors(),
        ]);
    }

    public function update(string $id): void
    {
        Acl::authorize('product.manage');
        $pid = (int) $id;
        $product = Product::find($pid);
        if (!$product) {
            abort(404, '产品不存在');
        }
        [$data, $errors] = $this->validate();
        if ($errors) {
            $this->redirectWithErrors('/products/' . $pid . '/edit', $errors, $data);
        }
        Product::updateById($pid, $data);
        ActivityLog::operation('产品管理', '编辑产品', '编辑产品 #' . $pid . '（' . $data['name'] . '）', 'product', $pid);
        flash('success', '产品已更新');
        redirect('/products');
    }

    public function destroy(string $id): void
    {
        Acl::authorize('product.manage');
        $pid = (int) $id;
        $product = Product::find($pid);
        if (!$product) {
            abort(404, '产品不存在');
        }
        Product::deleteById($pid);
        ActivityLog::operation('产品管理', '删除产品', '删除产品 #' . $pid . '（' . $product['name'] . '）', 'product', $pid);
        flash('success', '产品已删除');
        redirect('/products');
    }

    private function validate(): array
    {
        $name = trim((string) input('name', ''));
        $priceRaw = trim((string) input('price', '0'));
        $data = [
            'name'        => $name,
            'code'        => trim((string) input('code', '')) ?: null,
            'category'    => trim((string) input('category', '')) ?: null,
            'unit'        => trim((string) input('unit', '套')) ?: '套',
            'price'       => is_numeric($priceRaw) ? round(max(0, (float) $priceRaw), 2) : 0.0,
            'status'      => (int) input('status', 1) === 0 ? 0 : 1,
            'description' => trim((string) input('description', '')) ?: null,
        ];
        $errors = [];
        if ($name === '') {
            $errors['name'] = '请填写产品名称';
        }
        if ($priceRaw !== '' && (!is_numeric($priceRaw) || (float) $priceRaw < 0)) {
            $errors['price'] = '单价必须为不小于 0 的数字';
        }
        return [$data, $errors];
    }
}
