<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\Acl;

/**
 * 客资批量导入：CSV 解析 + 逐行校验入库
 *
 * 设计约定：
 *   - 首行为表头，按表头别名自动映射字段，顺序无关；
 *   - 手机号为查重主键：文件内重复、与系统内重复的行直接跳过并给出原因；
 *   - 单行失败不影响其余行，结束后返回逐行错误报告。
 */
class CustomerImportService
{
    /** 单次导入行数上限（防止超大文件拖垮请求） */
    public const LIMIT_ROWS = 2000;

    /** 单个上传文件大小上限（字节） */
    public const LIMIT_BYTES = 5242880;

    /** 表头别名 => 字段名（按顺序取第一个命中的表头） */
    private const HEADER_ALIASES = [
        'name'           => ['客户姓名', '姓名', '名字', '客户名称'],
        'contact'        => ['联系人', '联系人姓名'],
        'phone'          => ['联系电话', '手机号码', '电话', '手机号', '手机', '号码'],
        'wechat'         => ['微信号', '微信', 'weixin', 'wechat'],
        'email'          => ['电子邮箱', '电子邮件', '邮箱', 'email'],
        'company'        => ['公司名称', '公司', '单位'],
        'industry'       => ['所属行业', '行业'],
        'tags'           => ['客户标签', '标签'],
        'region'         => ['所在区域', '区域', '地区'],
        'source'         => ['渠道来源', '渠道', '来源'],
        'intent'         => ['客户意向', '意向'],
        'status'         => ['客户状态', '状态'],
        'priority'       => ['优先级'],
        'owner'          => ['跟进人', '归属人', '分配给', '负责人'],
        'deal_amount'    => ['成交金额', '金额'],
        'next_follow_at' => ['下次跟进时间', '下次跟进'],
        'remark'         => ['备注', '说明'],
    ];

    /**
     * 解析 CSV 文件
     *
     * @return array{headers:array<int,string>, map:array<string,int>, rows:array<int,array<int,string>>, missing:array<int,string>, truncated:bool}
     */
    public static function parse(string $path): array
    {
        $content = (string) file_get_contents($path);

        // 编码识别：带 BOM 视为 UTF-8；否则优先按 UTF-8 校验，失败再按 GB18030（Excel 中文默认编码）转换
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        } elseif ($content !== '' && !mb_check_encoding($content, 'UTF-8')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'GB18030');
            if (is_string($converted)) {
                $content = $converted;
            }
        }

        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $headers = [];
        $map = [];
        $rows = [];
        $totalDataLines = 0;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            // PHP 8.4 起 str_getcsv 的 $escape 默认值将被弃用，显式传入保持行为一致
            $cells = array_map(static fn($c) => trim((string) $c), (array) str_getcsv($line, ',', '"', '\\'));
            if (!$headers) {
                $headers = $cells;
                $map = self::mapHeaders($headers);
                continue;
            }
            if (implode('', $cells) === '') {
                continue;   // 整行为空，跳过
            }
            $totalDataLines++;
            if (count($rows) < self::LIMIT_ROWS) {
                $rows[] = $cells;
            }
        }

        $missing = [];
        if (!isset($map['name'])) {
            $missing[] = '客户姓名（表头：姓名 / 客户姓名）';
        }

        return [
            'headers'   => $headers,
            'map'       => $map,
            'rows'      => $rows,
            'missing'   => $missing,
            'truncated' => $totalDataLines > count($rows),
        ];
    }

    /**
     * 执行导入
     *
     * @param array $rows    parse() 返回的行
     * @param array $map     parse() 返回的表头映射
     * @param array $options owner_mode: pool|user|column；assigned_to: 指定员工 ID
     * @return array{imported:int, skipped:int, failed:int, failures:array<int,string>}
     */
    public static function run(array $rows, array $map, array $options): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'failures' => []];
        if (isset($map['name']) === false) {
            $result['failed'] = count($rows);
            $result['failures'][] = '未找到「客户姓名」列，无法导入';
            return $result;
        }

        // 归属人名字 => ID 映射（按当前用户的可分配范围）
        $ownerByName = [];
        foreach (Acl::assignableUsers() as $id => $label) {
            $ownerByName[self::cleanName((string) $label)] = (int) $id;
        }

        $intents    = (array) config('business.intents', []);
        $statuses   = (array) config('business.statuses', []);
        $priorities = (array) config('business.priorities', []);

        $seenPhones = [];

        foreach ($rows as $index => $row) {
            $lineNo = $index + 2;   // 第 1 行是表头
            $get = static function (string $field) use ($map, $row): string {
                if (!isset($map[$field])) {
                    return '';
                }
                return trim((string) ($row[$map[$field]] ?? ''));
            };

            $name = $get('name');
            if ($name === '') {
                $result['failed']++;
                $result['failures'][] = "第 {$lineNo} 行：缺少客户姓名";
                continue;
            }

            $phone = preg_replace('/[\s\-–—]/', '', $get('phone')) ?? '';
            if ($phone !== '' && !preg_match('/^\+?861[3-9]\d{9}$|^1[3-9]\d{9}$/', $phone)) {
                $result['failed']++;
                $result['failures'][] = "第 {$lineNo} 行（{$name}）：联系电话格式不正确「{$get('phone')}」";
                continue;
            }
            if (strncmp($phone, '+86', 3) === 0 && strlen($phone) === 14) {
                $phone = substr($phone, 3);
            } elseif (strncmp($phone, '86', 2) === 0 && strlen($phone) === 13) {
                $phone = substr($phone, 2);
            }

            // 查重：文件内重复 + 与系统内重复
            if ($phone !== '') {
                if (isset($seenPhones[$phone])) {
                    $result['skipped']++;
                    $result['failures'][] = "第 {$lineNo} 行（{$name}）：号码与文件内第 {$seenPhones[$phone]} 行重复，已跳过";
                    continue;
                }
                $exists = Customer::findByPhone($phone);
                if ($exists) {
                    $result['skipped']++;
                    $result['failures'][] = "第 {$lineNo} 行（{$name}）：号码已存在客资 #{$exists['id']}（{$exists['name']}），已跳过";
                    continue;
                }
                $seenPhones[$phone] = $lineNo;
            }

            $data = [
                'name'    => $name,
                'contact' => $get('contact') !== '' ? $get('contact') : $name,
                'phone'   => $phone !== '' ? $phone : null,
                'wechat'  => $get('wechat') ?: null,
                'email'   => $get('email') ?: null,
                'company' => $get('company') ?: null,
                'industry' => $get('industry') ?: null,
                'tags'     => Customer::normalizeTags($get('tags')),
                'region'  => $get('region') ?: null,
                'source'  => $get('source') ?: null,
                'intent'  => self::pickCode($get('intent'), $intents),
                'status'  => self::pickCode($get('status'), $statuses),
                'priority' => self::pickCode($get('priority'), $priorities) ?? 'medium',
                'remark'  => $get('remark') ?: null,
                'next_follow_at' => $get('next_follow_at') !== '' ? CustomerService::normalizeDateTime($get('next_follow_at')) : null,
            ];

            $dealAmount = $get('deal_amount');
            if ($dealAmount !== '') {
                if (!is_numeric($dealAmount) || (float) $dealAmount < 0) {
                    $result['failed']++;
                    $result['failures'][] = "第 {$lineNo} 行（{$name}）：成交金额不是合法数字「{$dealAmount}」";
                    continue;
                }
                $data['deal_amount'] = round((float) $dealAmount, 2);
            }

            // 归属：公海 / 指定员工 / 按文件「跟进人」列
            $ownerMode = (string) ($options['owner_mode'] ?? 'pool');
            if ($ownerMode === 'user' && !empty($options['assigned_to'])) {
                $data['assigned_to'] = (int) $options['assigned_to'];
            } elseif ($ownerMode === 'column') {
                $ownerName = self::cleanName($get('owner'));
                if ($ownerName === '') {
                    $result['failed']++;
                    $result['failures'][] = "第 {$lineNo} 行（{$name}）：归属方式为「按文件跟进人」，但该行未填写跟进人";
                    continue;
                }
                if (!isset($ownerByName[$ownerName])) {
                    $result['failed']++;
                    $result['failures'][] = "第 {$lineNo} 行（{$name}）：跟进人「{$ownerName}」不在您的可分配范围内";
                    continue;
                }
                $data['assigned_to'] = $ownerByName[$ownerName];
            }

            try {
                CustomerService::create($data);
                $result['imported']++;
            } catch (\RuntimeException $e) {
                $result['failed']++;
                $result['failures'][] = "第 {$lineNo} 行（{$name}）：{$e->getMessage()}";
            }
        }

        return $result;
    }

    /**
     * 生成导入模板 CSV
     */
    public static function templateHeaders(): array
    {
        return ['客户姓名', '联系人', '联系电话', '微信', '邮箱', '公司', '所属行业', '所在区域',
            '渠道来源', '客户意向', '优先级', '跟进人', '成交金额', '下次跟进时间', '备注'];
    }

    /**
     * 表头 => 字段映射
     *
     * @return array<string,int>
     */
    private static function mapHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $title) {
            $title = self::cleanName($title);
            if ($title === '') {
                continue;
            }
            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (isset($map[$field])) {
                    continue;
                }
                foreach ($aliases as $alias) {
                    if (strcasecmp($title, $alias) === 0) {
                        $map[$field] = $index;
                        break;
                    }
                }
            }
        }
        return $map;
    }

    /**
     * 值 → 字典码：本身是码直接用，否则按显示名匹配，识别不了返回 null
     */
    private static function pickCode(string $value, array $dict): ?string
    {
        if ($value === '') {
            return null;
        }
        if (array_key_exists($value, $dict)) {
            return $value;
        }
        foreach ($dict as $code => $meta) {
            $label = is_array($meta) ? ($meta['label'] ?? '') : (string) $meta;
            if ($label !== '' && strcasecmp($label, $value) === 0) {
                return (string) $code;
            }
        }
        return null;
    }

    /**
     * 清理名称：去空格 / BOM，去掉 "[部门] " 前缀
     */
    private static function cleanName(string $value): string
    {
        $value = trim(str_replace("\xEF\xBB\xBF", '', $value));
        return preg_replace('/^[^\]]*\]\s*/u', '', $value) ?? $value;
    }
}
