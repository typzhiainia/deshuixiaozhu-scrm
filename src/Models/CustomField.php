<?php

namespace App\Models;

use App\Support\Database;

/**
 * 自定义字段模型（全行业通用 EAV 架构）
 */
class CustomField extends Model
{
    protected static string $table = 'custom_fields';

    /** 支持的字段类型 */
    public const TYPES = [
        'text'        => '单行文本',
        'textarea'    => '多行文本',
        'number'      => '数字',
        'date'        => '日期',
        'datetime'    => '日期时间',
        'select'      => '下拉单选',
        'radio'       => '单选框',
        'multiselect' => '多选',
        'checkbox'    => '开关/勾选',
    ];

    /** 需要配置选项列表的类型 */
    public const OPTION_TYPES = ['select', 'radio', 'multiselect'];

    /**
     * 常见行业预设模板（一键导入，导入后仍可自由增删改）
     */
    public const PRESETS = [
        'edu' => [
            'name'   => '教育培训',
            'fields' => [
                ['field_key' => 'edu_grade', 'label' => '学员年级/阶段', 'field_type' => 'select', 'options' => ['小学', '初中', '高中', '大学', '在职提升'], 'show_in_list' => 1],
                ['field_key' => 'edu_subject', 'label' => '意向科目/课程', 'field_type' => 'text', 'placeholder' => '如：英语口语、考研数学', 'show_in_list' => 1],
                ['field_key' => 'edu_budget', 'label' => '学费预算', 'field_type' => 'select', 'options' => ['3000以下', '3000-1万', '1-3万', '3万以上']],
                ['field_key' => 'edu_trial_time', 'label' => '预约试听时间', 'field_type' => 'datetime'],
            ],
        ],
        'medical' => [
            'name'   => '医美/健康咨询',
            'fields' => [
                ['field_key' => 'med_project', 'label' => '咨询项目', 'field_type' => 'text', 'placeholder' => '如：皮肤管理、口腔正畸', 'show_in_list' => 1],
                ['field_key' => 'med_budget', 'label' => '预计消费范围', 'field_type' => 'select', 'options' => ['5000以下', '5000-2万', '2-5万', '5万以上']],
                ['field_key' => 'med_visit_time', 'label' => '预约到店时间', 'field_type' => 'datetime', 'show_in_list' => 1],
                ['field_key' => 'med_visited', 'label' => '已到店面诊', 'field_type' => 'checkbox'],
            ],
        ],
        'decor' => [
            'name'   => '装修/家居建材',
            'fields' => [
                ['field_key' => 'dec_area', 'label' => '房屋面积（㎡）', 'field_type' => 'number', 'placeholder' => '如：120', 'show_in_list' => 1],
                ['field_key' => 'dec_style', 'label' => '装修风格', 'field_type' => 'select', 'options' => ['现代简约', '奶油风', '北欧风', '新中式', '轻奢', '其他']],
                ['field_key' => 'dec_budget', 'label' => '装修预算', 'field_type' => 'select', 'options' => ['10万以下', '10-20万', '20-50万', '50万以上'], 'show_in_list' => 1],
                ['field_key' => 'dec_handover', 'label' => '预计交房日期', 'field_type' => 'date'],
                ['field_key' => 'dec_address', 'label' => '楼盘/小区地址', 'field_type' => 'text'],
            ],
        ],
        'b2b' => [
            'name'   => '企业服务/B2B',
            'fields' => [
                ['field_key' => 'b2b_scale', 'label' => '企业规模', 'field_type' => 'select', 'options' => ['10人以下', '10-50人', '50-200人', '200-500人', '500人以上'], 'show_in_list' => 1],
                ['field_key' => 'b2b_decision', 'label' => '联系人角色', 'field_type' => 'select', 'options' => ['老板/决策人', '部门负责人', '采购/经办', '使用人']],
                ['field_key' => 'b2b_budget', 'label' => '年度预算', 'field_type' => 'select', 'options' => ['1万以下', '1-5万', '5-20万', '20万以上'], 'show_in_list' => 1],
                ['field_key' => 'b2b_needs', 'label' => '核心需求痛点', 'field_type' => 'multiselect', 'options' => ['降本增效', '线索获客', '团队管理', '系统集成', '合规风控']],
            ],
        ],
        'estate' => [
            'name'   => '房产置业',
            'fields' => [
                ['field_key' => 'est_type', 'label' => '需求类型', 'field_type' => 'radio', 'options' => ['新房', '二手房', '租房', '商铺/写字楼'], 'show_in_list' => 1],
                ['field_key' => 'est_rooms', 'label' => '意向户型', 'field_type' => 'select', 'options' => ['一居', '两居', '三居', '四居及以上']],
                ['field_key' => 'est_budget', 'label' => '总价预算（万）', 'field_type' => 'number', 'placeholder' => '如：200', 'show_in_list' => 1],
                ['field_key' => 'est_view_time', 'label' => '预约看房时间', 'field_type' => 'datetime'],
            ],
        ],
    ];

    /**
     * 获取全部字段定义（按排序值升序）
     */
    public static function all(): array
    {
        try {
            return Database::all(
                'SELECT * FROM custom_fields ORDER BY sort_order ASC, id ASC'
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 获取已启用的字段定义
     */
    public static function active(): array
    {
        try {
            return Database::all(
                'SELECT * FROM custom_fields WHERE status = 1 ORDER BY sort_order ASC, id ASC'
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 获取在客户列表与导出中展示的启用字段
     */
    public static function listFields(): array
    {
        try {
            return Database::all(
                'SELECT * FROM custom_fields WHERE status = 1 AND show_in_list = 1 ORDER BY sort_order ASC, id ASC'
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function findByKey(string $key, ?int $exceptId = null): ?array
    {
        $sql = 'SELECT * FROM custom_fields WHERE field_key = ?';
        $params = [$key];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::one($sql, $params);
    }

    /**
     * 解析字段选项数组
     *
     * @return array<int, string>
     */
    public static function parseOptions(array $field): array
    {
        $raw = (string) ($field['options'] ?? '');
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $item) {
            $s = trim((string) $item);
            if ($s !== '') {
                $out[] = $s;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * 将表单多行/逗号文本规整为选项数组
     *
     * @return array<int, string>
     */
    public static function normalizeOptionsText(string $text): array
    {
        $parts = preg_split('/[\r\n,，]+/u', $text) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $s = trim($p);
            if ($s !== '' && mb_strlen($s, 'UTF-8') <= 60) {
                $out[] = $s;
            }
        }
        return array_values(array_unique(array_slice($out, 0, 50)));
    }

    /**
     * 生成合法 field_key
     */
    public static function sanitizeKey(string $raw): string
    {
        $key = strtolower(trim($raw));
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
        $key = trim($key, '_');
        if ($key === '') {
            return 'cf_' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        if (preg_match('/^[0-9]/', $key)) {
            $key = 'cf_' . $key;
        }
        return substr($key, 0, 48);
    }

    /**
     * 获取单个客户的自定义字段值（key 为 field_id）
     *
     * @return array<int, string>
     */
    public static function valuesForCustomer(int $customerId): array
    {
        try {
            $rows = Database::all(
                'SELECT field_id, value FROM customer_custom_values WHERE customer_id = ?',
                [$customerId]
            );
        } catch (\Throwable $e) {
            return [];
        }
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['field_id']] = (string) ($row['value'] ?? '');
        }
        return $map;
    }

    /**
     * 批量获取多个客户的自定义字段值（避免列表/导出 N+1）
     *
     * @param array<int, int> $customerIds
     * @return array<int, array<int, string>> [customer_id => [field_id => value]]
     */
    public static function valuesForCustomers(array $customerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn($v) => $v > 0)));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $rows = Database::all(
                "SELECT customer_id, field_id, value FROM customer_custom_values WHERE customer_id IN ({$placeholders})",
                $ids
            );
        } catch (\Throwable $e) {
            return [];
        }
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['customer_id']][(int) $row['field_id']] = (string) ($row['value'] ?? '');
        }
        return $map;
    }

    /**
     * 校验并规整表单提交的自定义字段值
     *
     * @param array $rawValues 表单 custom_fields[*] 数组（key 为 field_id）
     * @return array{0: array<int, string|null>, 1: array<string, string>} [normalizedMap, errors]
     */
    public static function validateAndNormalize(array $rawValues): array
    {
        $fields = self::active();
        $normalized = [];
        $errors = [];

        foreach ($fields as $field) {
            $fid = (int) $field['id'];
            $type = (string) $field['field_type'];
            $label = (string) $field['label'];
            $required = !empty($field['is_required']);
            $errKey = 'cf_' . $fid;
            $raw = $rawValues[$fid] ?? ($rawValues[(string) $fid] ?? null);

            if ($type === 'checkbox') {
                $val = (!empty($raw) && $raw !== '0' && $raw !== 'false') ? '1' : '0';
                if ($required && $val !== '1') {
                    $errors[$errKey] = "请勾选「{$label}」";
                }
                $normalized[$fid] = $val;
                continue;
            }

            if ($type === 'multiselect') {
                $options = self::parseOptions($field);
                $arr = is_array($raw) ? $raw : (is_string($raw) && trim($raw) !== '' ? explode(',', $raw) : []);
                $clean = [];
                foreach ($arr as $item) {
                    $s = trim((string) $item);
                    if ($s !== '' && (!$options || in_array($s, $options, true))) {
                        $clean[] = $s;
                    }
                }
                $clean = array_values(array_unique($clean));
                if ($required && !$clean) {
                    $errors[$errKey] = "请至少选择一项「{$label}」";
                }
                $normalized[$fid] = $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : null;
                continue;
            }

            $val = is_scalar($raw) ? trim((string) $raw) : '';
            if ($val === '') {
                if ($required) {
                    $errors[$errKey] = "请填写「{$label}」";
                }
                $normalized[$fid] = null;
                continue;
            }

            if ($type === 'number') {
                if (!is_numeric($val)) {
                    $errors[$errKey] = "「{$label}」必须是有效数字";
                }
            } elseif (in_array($type, ['select', 'radio'], true)) {
                $options = self::parseOptions($field);
                if ($options && !in_array($val, $options, true)) {
                    $errors[$errKey] = "「{$label}」选项无效";
                }
            } elseif ($type === 'datetime') {
                $val = str_replace('T', ' ', $val);
                if (strlen($val) === 16) {
                    $val .= ':00';
                }
            } elseif ($type === 'textarea') {
                if (mb_strlen($val, 'UTF-8') > 2000) {
                    $errors[$errKey] = "「{$label}」最多 2000 字";
                }
            } else {
                if (mb_strlen($val, 'UTF-8') > 500) {
                    $errors[$errKey] = "「{$label}」最多 500 字";
                }
            }

            $normalized[$fid] = $val;
        }

        return [$normalized, $errors];
    }

    /**
     * 保存客户的自定义字段值（兼容 SQLite 与 MySQL）
     *
     * @param array<int, string|null> $normalizedMap
     */
    public static function saveValues(int $customerId, array $normalizedMap): void
    {
        if (!$normalizedMap) {
            return;
        }
        $now = now();
        foreach ($normalizedMap as $fieldId => $value) {
            $fid = (int) $fieldId;
            if ($value === null || $value === '') {
                Database::delete('customer_custom_values', 'customer_id = ? AND field_id = ?', [$customerId, $fid]);
                continue;
            }
            $exists = Database::value(
                'SELECT id FROM customer_custom_values WHERE customer_id = ? AND field_id = ?',
                [$customerId, $fid],
                null
            );
            if ($exists !== null) {
                Database::update(
                    'customer_custom_values',
                    ['value' => (string) $value, 'updated_at' => $now],
                    'id = ?',
                    [(int) $exists]
                );
            } else {
                Database::insert('customer_custom_values', [
                    'customer_id' => $customerId,
                    'field_id'    => $fid,
                    'value'       => (string) $value,
                    'updated_at'  => $now,
                ]);
            }
        }
    }

    /**
     * 合并客户时，将从客户的非空自定义字段值补全到主客户
     */
    public static function mergeValues(int $primaryId, int $secondaryId): void
    {
        $pVals = self::valuesForCustomer($primaryId);
        $sVals = self::valuesForCustomer($secondaryId);
        $toSave = [];
        foreach ($sVals as $fid => $val) {
            if ($val !== '' && (!isset($pVals[$fid]) || trim($pVals[$fid]) === '')) {
                $toSave[$fid] = $val;
            }
        }
        if ($toSave) {
            self::saveValues($primaryId, $toSave);
        }
        self::deleteByCustomer($secondaryId);
    }

    public static function deleteByCustomer(int $customerId): void
    {
        try {
            Database::delete('customer_custom_values', 'customer_id = ?', [$customerId]);
        } catch (\Throwable $e) {
            // 忽略
        }
    }

    /**
     * 删除字段定义及其所有客户取值
     */
    public static function deleteField(int $fieldId): void
    {
        Database::delete('customer_custom_values', 'field_id = ?', [$fieldId]);
        self::deleteById($fieldId);
    }

    /**
     * 格式化自定义字段值用于展示/导出
     */
    public static function formatValue(array $field, ?string $raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        $type = (string) ($field['field_type'] ?? 'text');
        if ($type === 'checkbox') {
            return $raw === '1' ? '是' : '否';
        }
        if ($type === 'multiselect') {
            $arr = json_decode($raw, true);
            return is_array($arr) ? implode('、', $arr) : $raw;
        }
        if ($type === 'datetime') {
            return substr($raw, 0, 16);
        }
        return $raw;
    }

    /**
     * 解码 multiselect 当前值数组
     *
     * @return array<int, string>
     */
    public static function decodeMulti(?string $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_map('strval', $decoded));
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn($v) => $v !== ''));
    }

    /**
     * 一键导入行业预设字段（已存在相同 field_key 的跳过）
     */
    public static function applyPreset(string $code): int
    {
        if (!isset(self::PRESETS[$code])) {
            throw new \RuntimeException('未知的行业模板');
        }
        $now = now();
        $maxSort = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) FROM custom_fields', [], 0);
        $added = 0;
        foreach (self::PRESETS[$code]['fields'] as $def) {
            if (self::findByKey($def['field_key'])) {
                continue;
            }
            $maxSort += 10;
            self::insert([
                'field_key'    => $def['field_key'],
                'label'        => $def['label'],
                'field_type'   => $def['field_type'],
                'options'      => isset($def['options']) ? json_encode($def['options'], JSON_UNESCAPED_UNICODE) : null,
                'placeholder'  => $def['placeholder'] ?? null,
                'is_required'  => !empty($def['is_required']) ? 1 : 0,
                'show_in_list' => !empty($def['show_in_list']) ? 1 : 0,
                'sort_order'   => $maxSort,
                'status'       => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $added++;
        }
        return $added;
    }

    /**
     * 返回用于 JSON API 的客户自定义字段列表（含定义 + 值 + 展示文本）
     *
     * @return array<int, array<string, mixed>>
     */
    public static function apiPayloadForCustomer(int $customerId): array
    {
        $fields = self::active();
        if (!$fields) {
            return [];
        }
        $values = self::valuesForCustomer($customerId);
        $result = [];
        foreach ($fields as $f) {
            $fid = (int) $f['id'];
            $raw = $values[$fid] ?? '';
            $result[] = [
                'id'            => $fid,
                'field_key'     => (string) $f['field_key'],
                'label'         => (string) $f['label'],
                'field_type'    => (string) $f['field_type'],
                'options'       => self::parseOptions($f),
                'is_required'   => (bool) $f['is_required'],
                'value'         => $raw,
                'display_value' => self::formatValue($f, $raw),
            ];
        }
        return $result;
    }
}
