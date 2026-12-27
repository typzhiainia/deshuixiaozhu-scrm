<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Support\Notifier;
use App\Support\Setting;

/**
 * 广告平台线索接入适配器（零外部依赖）：
 * 支持巨量引擎（飞鱼CRM）、百度（基木鱼/营销通）、腾讯广点通、快手磁力。
 *
 * 管理员只需在「系统参数 → 广告平台线索接入」填写对应平台的 AppID / Secret 即可启用。
 */
class AdPlatformService
{
    /** @var array<string,array{label:string,source:string,doc_hint:string}> */
    public const PLATFORMS = [
        'oceanengine' => [
            'label'    => '巨量引擎（抖音 / 飞鱼CRM）',
            'source'   => '巨量引擎',
            'doc_hint' => '填入巨量开放平台 AppID / Secret 及可选 AccessToken',
        ],
        'douyin_local' => [
            'label'    => '巨量本地推（抖音生活服务）',
            'source'   => '巨量本地推',
            'doc_hint' => '填入巨量本地推 AppID / Secret（权限点：本地推管理 100000005，接口 /tools/clue/life/get/）',
        ],
        'baidu' => [
            'label'    => '百度（基木鱼 / 营销通）',
            'source'   => '百度广告',
            'doc_hint' => '填入百度营销开发者 AppID / Secret 及可选 Token',
        ],
        'tencent' => [
            'label'    => '腾讯广告（广点通）',
            'source'   => '腾讯广告',
            'doc_hint' => '填入腾讯营销 API ClientID(AppID) / ClientSecret',
        ],
        'kuaishou' => [
            'label'    => '快手磁力引擎',
            'source'   => '快手广告',
            'doc_hint' => '填入快手开放平台 AppID / Secret',
        ],
    ];

    public static function settingKeys(): array
    {
        $keys = [];
        foreach (array_keys(self::PLATFORMS) as $code) {
            $keys[] = "ad_{$code}_enabled";
            $keys[] = "ad_{$code}_app_id";
            $keys[] = "ad_{$code}_app_secret";
            $keys[] = "ad_{$code}_access_token";
            $keys[] = "ad_{$code}_callback_secret";
        }
        return $keys;
    }

    public static function isSupported(string $platform): bool
    {
        return isset(self::PLATFORMS[strtolower(trim($platform))]);
    }

    public static function config(string $platform): array
    {
        $code = strtolower(trim($platform));
        return [
            'enabled'         => (string) Setting::get("ad_{$code}_enabled", '0') === '1',
            'app_id'          => trim((string) Setting::get("ad_{$code}_app_id", '')),
            'app_secret'      => trim((string) Setting::get("ad_{$code}_app_secret", '')),
            'access_token'    => trim((string) Setting::get("ad_{$code}_access_token", '')),
            'callback_secret' => trim((string) Setting::get("ad_{$code}_callback_secret", '')),
        ];
    }

    public static function expectedSecret(string $platform): string
    {
        $cfg = self::config($platform);
        if ($cfg['callback_secret'] !== '') {
            return $cfg['callback_secret'];
        }
        return trim((string) Setting::get('webhook_secret', ''));
    }

    /**
     * 将各广告平台不同结构的 Webhook 回调 JSON 归一化为统一客资字段
     *
     * @return array{name:string,phone:string,company:?string,wechat:?string,region:?string,source:string,remark:?string,tags:?string,external_id:?string}
     */
    public static function parseWebhookPayload(string $platform, array $payload): array
    {
        $code = strtolower(trim($platform));
        $meta = self::PLATFORMS[$code] ?? ['source' => '外部Webhook'];
        $source = $meta['source'];

        // 解包常见嵌套容器
        $d = $payload;
        foreach (['data', 'clue_info', 'clue', 'leads_info', 'lead_info'] as $wrap) {
            if (isset($d[$wrap]) && is_array($d[$wrap])) {
                // 如果是列表形态（取第一条）
                if (isset($d[$wrap][0]) && is_array($d[$wrap][0])) {
                    $d = $d[$wrap][0];
                } else {
                    $d = $d[$wrap];
                }
                break;
            }
        }

        $pick = static function (array $src, array $keys, string $default = ''): string {
            foreach ($keys as $k) {
                if (isset($src[$k]) && is_scalar($src[$k]) && trim((string) $src[$k]) !== '') {
                    return trim((string) $src[$k]);
                }
            }
            return $default;
        };

        $name = $pick($d, ['name', 'user_name', 'leads_name', 'contact', 'customer_name', 'username']);
        $phone = $pick($d, ['telphone', 'telephone', 'phone', 'mobile', 'leads_tel', 'tel', 'cellphone']);
        $phone = preg_replace('/[\s\-–—()]/', '', $phone) ?? '';
        if (preg_match('/^\+?86(1[3-9]\d{9})$/', $phone, $m)) {
            $phone = $m[1];
        }

        $region = $pick($d, ['city_name', 'city', 'province', 'region', 'address', 'area']);
        $company = $pick($d, ['company', 'company_name', 'corp_name']);
        $wechat = $pick($d, ['wechat', 'weixin', 'wx']);
        $externalId = $pick($d, ['clue_id', 'leads_id', 'lead_id', 'id', 'event_id']);
        $formName = $pick($d, ['form_name', 'form_title', 'page_name', 'site_name', 'ad_name']);
        $rawRemark = $pick($d, ['remark', 'remark_dict', 'note', 'comment', 'message']);

        $remarkParts = [];
        if ($externalId !== '') {
            $remarkParts[] = "平台线索ID：{$externalId}";
        }
        if ($formName !== '') {
            $remarkParts[] = "落地页/表单：{$formName}";
        }
        if ($rawRemark !== '') {
            $remarkParts[] = $rawRemark;
        }

        $tags = Customer::normalizeTags($pick($d, ['tags', 'label']) ?: $source);

        return [
            'name'        => $name !== '' ? mb_substr($name, 0, 60) : ($phone !== '' ? '线索-' . substr($phone, -4) : ''),
            'phone'       => $phone,
            'company'     => $company !== '' ? $company : null,
            'wechat'      => $wechat !== '' ? $wechat : null,
            'region'      => $region !== '' ? $region : null,
            'source'      => $source,
            'remark'      => $remarkParts ? implode('；', $remarkParts) : null,
            'tags'        => $tags,
            'external_id' => $externalId !== '' ? $externalId : null,
        ];
    }

    /**
     * 统一入库流程：去重 -> 归属地 -> 自动分配 -> 日志 -> 群通知
     *
     * @return array{duplicate:bool,customer_id:int,assigned_to:?int,message:string}
     */
    public static function ingestLead(array $lead): array
    {
        $name = trim((string) ($lead['name'] ?? ''));
        $phone = trim((string) ($lead['phone'] ?? ''));
        if ($name === '' && $phone === '') {
            throw new \RuntimeException('至少需要提供客户姓名（name）或手机号（phone）');
        }
        if ($name === '') {
            $name = '线索-' . substr($phone, -4);
        }

        if ($phone !== '') {
            $exists = Customer::findByPhone($phone);
            if ($exists) {
                return [
                    'duplicate'   => true,
                    'customer_id' => (int) $exists['id'],
                    'assigned_to' => $exists['assigned_to'] !== null ? (int) $exists['assigned_to'] : null,
                    'message'     => '手机号已存在，已跳过重复入库',
                ];
            }
        }

        $now = now();
        $row = Customer::attachPhoneArea([
            'name'         => mb_substr($name, 0, 60),
            'contact'      => mb_substr($name, 0, 60),
            'phone'        => $phone !== '' ? $phone : null,
            'wechat'       => $lead['wechat'] ?? null,
            'company'      => $lead['company'] ?? null,
            'region'       => $lead['region'] ?? null,
            'source'       => (string) ($lead['source'] ?? '外部Webhook'),
            'status'       => 'pool',
            'priority'     => 'medium',
            'tags'         => $lead['tags'] ?? null,
            'remark'       => $lead['remark'] ?? null,
            'follow_count' => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $customerId = Customer::insert($row);
        $assignedTo = CustomerService::autoAssign($customerId);

        ActivityLog::customerLog($customerId, 'create', [
            'operator_id'   => null,
            'operator_name' => '广告接入',
            'reason'        => '来源：' . $row['source'] . ($lead['external_id'] ? '（ID：' . $lead['external_id'] . '）' : ''),
        ]);

        Notifier::send(
            '新线索接入 · ' . $row['source'],
            "客户：{$name}\n电话：" . ($phone ?: '—')
            . ($assignedTo ? "\n已自动分配给员工 #{$assignedTo}" : "\n已进入公海池")
        );

        return [
            'duplicate'   => false,
            'customer_id' => $customerId,
            'assigned_to' => $assignedTo,
            'message'     => '线索接收成功',
        ];
    }

    /**
     * 按广告平台约定补充顶层成功字段（如百度 errno=0、巨量 code=0、快手 result=1）
     */
    public static function formatWebhookResponse(string $platform, array $result): array
    {
        $code = strtolower(trim($platform));
        $base = ['ok' => true] + $result;
        if ($code === 'baidu') {
            return ['errno' => 0, 'errmsg' => 'ok'] + $base;
        }
        if ($code === 'oceanengine' || $code === 'douyin_local') {
            return ['code' => 0, 'message' => 'success'] + $base;
        }
        if ($code === 'tencent') {
            return ['code' => 0, 'msg' => 'success'] + $base;
        }
        if ($code === 'kuaishou') {
            return ['result' => 1, 'message' => 'ok'] + $base;
        }
        return $base;
    }

    /**
     * 给前台设置页展示用的各平台状态摘要
     *
     * @return array<string,array{label:string,source:string,doc_hint:string,callback_path:string,config:array}>
     */
    public static function overview(): array
    {
        $out = [];
        foreach (self::PLATFORMS as $code => $meta) {
            $out[$code] = $meta + [
                'callback_path' => '/api/webhooks/leads/' . $code,
                'config'        => self::config($code),
            ];
        }
        return $out;
    }
}
