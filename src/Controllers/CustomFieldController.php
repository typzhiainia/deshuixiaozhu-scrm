<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\CustomField;
use App\Support\Acl;

/**
 * 自定义字段管理控制器（全行业通用，受 system.setting 权限控制）
 */
class CustomFieldController extends Controller
{
    public function index(): void
    {
        Acl::authorize('system.setting');

        $this->view('custom_fields.index', [
            'title'   => '自定义字段',
            'fields'  => CustomField::all(),
            'types'   => CustomField::TYPES,
            'presets' => CustomField::PRESETS,
        ]);
    }

    public function create(): void
    {
        Acl::authorize('system.setting');

        $this->view('custom_fields.form', [
            'title'  => '新增自定义字段',
            'field'  => null,
            'types'  => CustomField::TYPES,
            'errors' => take_errors(),
        ]);
    }

    public function store(): void
    {
        Acl::authorize('system.setting');

        [$data, $errors] = $this->validate();
        if ($errors) {
            $this->redirectWithErrors('/custom-fields/create', $errors, $data);
        }

        $now = now();
        $id = CustomField::insert($data + [
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ActivityLog::operation('系统管理', '新增自定义字段', '新增自定义字段 #' . $id . '（' . $data['label'] . '）', 'custom_field', $id);
        flash('success', '自定义字段「' . $data['label'] . '」已添加');
        redirect('/custom-fields');
    }

    public function edit(string $id): void
    {
        Acl::authorize('system.setting');

        $field = CustomField::find((int) $id);
        if (!$field) {
            abort(404, '自定义字段不存在');
        }

        $this->view('custom_fields.form', [
            'title'  => '编辑自定义字段 · ' . $field['label'],
            'field'  => $field,
            'types'  => CustomField::TYPES,
            'errors' => take_errors(),
        ]);
    }

    public function update(string $id): void
    {
        Acl::authorize('system.setting');

        $fid = (int) $id;
        $field = CustomField::find($fid);
        if (!$field) {
            abort(404, '自定义字段不存在');
        }

        [$data, $errors] = $this->validate($fid);
        if ($errors) {
            $this->redirectWithErrors('/custom-fields/' . $fid . '/edit', $errors, $data);
        }

        $data['updated_at'] = now();
        CustomField::updateById($fid, $data);

        ActivityLog::operation('系统管理', '编辑自定义字段', '编辑自定义字段 #' . $fid . '（' . $data['label'] . '）', 'custom_field', $fid);
        flash('success', '自定义字段「' . $data['label'] . '」已更新');
        redirect('/custom-fields');
    }

    public function toggle(string $id): void
    {
        Acl::authorize('system.setting');

        $fid = (int) $id;
        $field = CustomField::find($fid);
        if (!$field) {
            abort(404, '自定义字段不存在');
        }

        $next = !empty($field['status']) ? 0 : 1;
        CustomField::updateById($fid, ['status' => $next, 'updated_at' => now()]);
        ActivityLog::operation('系统管理', '切换自定义字段状态', ($next ? '启用' : '停用') . '自定义字段 #' . $fid, 'custom_field', $fid);
        flash('success', '已' . ($next ? '启用' : '停用') . '字段「' . $field['label'] . '」');
        redirect('/custom-fields');
    }

    public function destroy(string $id): void
    {
        Acl::authorize('system.setting');

        $fid = (int) $id;
        $field = CustomField::find($fid);
        if (!$field) {
            abort(404, '自定义字段不存在');
        }

        CustomField::deleteField($fid);
        ActivityLog::operation('系统管理', '删除自定义字段', '删除自定义字段 #' . $fid . '（' . $field['label'] . '）', 'custom_field', $fid);
        flash('success', '已删除字段「' . $field['label'] . '」及其历史数据');
        redirect('/custom-fields');
    }

    public function applyPreset(): void
    {
        Acl::authorize('system.setting');

        $code = trim((string) input('preset', ''));
        try {
            $added = CustomField::applyPreset($code);
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('/custom-fields');
        }

        $name = CustomField::PRESETS[$code]['name'] ?? $code;
        ActivityLog::operation('系统管理', '导入行业字段模板', '导入「' . $name . '」模板，新增 ' . $added . ' 个字段');
        if ($added > 0) {
            flash('success', "已导入「{$name}」模板，新增 {$added} 个字段，可按需修改或停用");
        } else {
            flash('info', "「{$name}」模板中的字段已全部存在，无需重复导入");
        }
        redirect('/custom-fields');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validate(?int $exceptId = null): array
    {
        $label = trim((string) input('label', ''));
        $rawKey = trim((string) input('field_key', ''));
        $type = trim((string) input('field_type', 'text'));
        $optionsText = (string) input('options_text', '');
        $placeholder = trim((string) input('placeholder', ''));
        $sortOrder = (int) input('sort_order', 0);
        $isRequired = !empty($_POST['is_required']) ? 1 : 0;
        $showInList = !empty($_POST['show_in_list']) ? 1 : 0;
        $status = !array_key_exists('status', $_POST) || !empty($_POST['status']) ? 1 : 0;

        $fieldKey = CustomField::sanitizeKey($rawKey);
        $errors = [];

        if ($label === '') {
            $errors['label'] = '请填写字段名称';
        } elseif (mb_strlen($label, 'UTF-8') > 80) {
            $errors['label'] = '字段名称最多 80 字';
        }

        if (!isset(CustomField::TYPES[$type])) {
            $errors['field_type'] = '不支持的字段类型';
        }

        if ($rawKey !== '' && CustomField::findByKey($fieldKey, $exceptId)) {
            $errors['field_key'] = '字段标识「' . $fieldKey . '」已被占用';
        }

        $options = null;
        if (in_array($type, CustomField::OPTION_TYPES, true)) {
            $parsed = CustomField::normalizeOptionsText($optionsText);
            if (!$parsed) {
                $errors['options_text'] = '单选/多选/下拉类型请至少填写一个选项（每行一个或逗号分隔）';
            } else {
                $options = json_encode($parsed, JSON_UNESCAPED_UNICODE);
            }
        }

        $data = [
            'field_key'    => $fieldKey,
            'label'        => $label,
            'field_type'   => $type,
            'options'      => $options,
            'placeholder'  => $placeholder !== '' ? mb_substr($placeholder, 0, 160, 'UTF-8') : null,
            'is_required'  => $isRequired,
            'show_in_list' => $showInList,
            'sort_order'   => $sortOrder,
            'status'       => $status,
        ];

        return [$data, $errors];
    }
}
