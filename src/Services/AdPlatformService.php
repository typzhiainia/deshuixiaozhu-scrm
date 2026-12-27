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
            $keys[] = "ad_{$code}_refresh_token";
            $keys[] = "ad_{$code}_token_expires_at";
            $keys[] = "ad_{$code}_advertiser_id";
            $keys[] = "ad_{$code}_aes_key";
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
            'enabled'          => (string) Setting::get("ad_{$code}_enabled", '0') === '1',
            'app_id'           => trim((string) Setting::get("ad_{$code}_app_id", '')),
            'app_secret'       => trim((string) Setting::get("ad_{$code}_app_secret", '')),
            'access_token'     => trim((string) Setting::get("ad_{$code}_access_token", '')),
            'refresh_token'    => trim((string) Setting::get("ad_{$code}_refresh_token", '')),
            'token_expires_at' => (int) Setting::get("ad_{$code}_token_expires_at", '0'),
            'advertiser_id'    => trim((string) Setting::get("ad_{$code}_advertiser_id", '')),
            'aes_key'          => trim((string) Setting::get("ad_{$code}_aes_key", '')),
            'callback_secret'  => trim((string) Setting::get("ad_{$code}_callback_secret", '')),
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
        $phone = $pick($d, ['telphone', 'telephone', 'phone', 'mobile', 'leads_telephone', 'leads_tel', 'tel', 'cellphone']);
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

    /**
     * 解密巨量引擎 / 巨量本地推线索敏感字段（AES-256-GCM，Base64(12B nonce + cipher + 16B tag)）
     */
    public static function decryptAesGcm(string $ciphertextB64, string $keyB64): ?string
    {
        if (!function_exists('openssl_decrypt')) {
            return null;
        }
        $raw = base64_decode($ciphertextB64, true);
        $key = base64_decode($keyB64, true);
        if ($raw === false || $key === false || strlen($key) !== 32 || strlen($raw) <= 28) {
            return null;
        }
        $nonce = substr($raw, 0, 12);
        $tag = substr($raw, -16);
        $cipher = substr($raw, 12, -16);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        return $plain === false ? null : $plain;
    }

    /**
     * 用 OAuth auth_code 换取 access_token / refresh_token 并保存
     *
     * @return array{ok:bool,message:string,data?:array}
     */
    public static function exchangeAuthCode(string $platform, string $authCode): array
    {
        $code = strtolower(trim($platform));
        $cfg = self::config($code);
        if ($cfg['app_id'] === '' || $cfg['app_secret'] === '') {
            return ['ok' => false, 'message' => '请先配置 AppID 与 AppSecret'];
        }

        if ($code === 'oceanengine' || $code === 'douyin_local') {
            $resp = self::httpRequest('POST', 'https://api.oceanengine.com/open_api/oauth2/access_token/', [
                'app_id'    => $cfg['app_id'],
                'secret'    => $cfg['app_secret'],
                'auth_code' => $authCode,
            ]);
            if ($resp['ok'] && isset($resp['json']['data']['access_token'])) {
                $d = $resp['json']['data'];
                self::saveTokens($code, (string) $d['access_token'], (string) ($d['refresh_token'] ?? ''), (int) ($d['expires_in'] ?? 86400));
                return ['ok' => true, 'message' => '授权换取成功', 'data' => $d];
            }
            return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '换取失败')];
        }

        if ($code === 'tencent') {
            $url = 'https://api.e.qq.com/oauth/token?' . http_build_query([
                'client_id'          => $cfg['app_id'],
                'client_secret'      => $cfg['app_secret'],
                'grant_type'         => 'authorization_code',
                'authorization_code' => $authCode,
            ]);
            $resp = self::httpRequest('GET', $url);
            if ($resp['ok'] && isset($resp['json']['data']['access_token'])) {
                $d = $resp['json']['data'];
                self::saveTokens($code, (string) $d['access_token'], (string) ($d['refresh_token'] ?? ''), (int) ($d['access_token_expires_in'] ?? 86400));
                return ['ok' => true, 'message' => '授权换取成功', 'data' => $d];
            }
            return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '换取失败')];
        }

        return ['ok' => false, 'message' => '该平台暂未实现 OAuth 自动换取，请在后台直接填入 AccessToken'];
    }

    /**
     * 刷新即将过期的 access_token 并持久化新的 refresh_token
     *
     * @return array{ok:bool,message:string}
     */
    public static function refreshAccessToken(string $platform): array
    {
        $code = strtolower(trim($platform));
        $cfg = self::config($code);
        if ($cfg['app_id'] === '' || $cfg['app_secret'] === '' || $cfg['refresh_token'] === '') {
            return ['ok' => false, 'message' => '缺少 AppID / AppSecret / refresh_token'];
        }

        if ($code === 'oceanengine' || $code === 'douyin_local') {
            $resp = self::httpRequest('POST', 'https://api.oceanengine.com/open_api/oauth2/refresh_token/', [
                'app_id'        => $cfg['app_id'],
                'secret'        => $cfg['app_secret'],
                'refresh_token' => $cfg['refresh_token'],
            ]);
            if ($resp['ok'] && isset($resp['json']['data']['access_token'])) {
                $d = $resp['json']['data'];
                self::saveTokens($code, (string) $d['access_token'], (string) ($d['refresh_token'] ?? $cfg['refresh_token']), (int) ($d['expires_in'] ?? 86400));
                return ['ok' => true, 'message' => 'Token 刷新成功'];
            }
            return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '刷新失败')];
        }

        if ($code === 'tencent') {
            $url = 'https://api.e.qq.com/oauth/token?' . http_build_query([
                'client_id'     => $cfg['app_id'],
                'client_secret' => $cfg['app_secret'],
                'grant_type'    => 'refresh_token',
                'refresh_token' => $cfg['refresh_token'],
            ]);
            $resp = self::httpRequest('GET', $url);
            if ($resp['ok'] && isset($resp['json']['data']['access_token'])) {
                $d = $resp['json']['data'];
                self::saveTokens($code, (string) $d['access_token'], (string) ($d['refresh_token'] ?? $cfg['refresh_token']), (int) ($d['access_token_expires_in'] ?? 86400));
                return ['ok' => true, 'message' => 'Token 刷新成功'];
            }
            return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '刷新失败')];
        }

        return ['ok' => false, 'message' => '该平台暂未实现自动刷新'];
    }

    /**
     * 主动拉取线索列表（支持 oceanengine / douyin_local / tencent）
     *
     * @return array{ok:bool,imported?:int,duplicate?:int,failed?:int,message?:string}
     */
    public static function pullLeads(string $platform, string $startTime, string $endTime, int $page = 1, int $pageSize = 50): array
    {
        $code = strtolower(trim($platform));
        $cfg = self::config($code);
        if ($cfg['access_token'] === '') {
            return ['ok' => false, 'message' => '缺少 AccessToken'];
        }

        $rows = [];
        if ($code === 'douyin_local' || $code === 'oceanengine') {
            $endpoint = $code === 'douyin_local'
                ? 'https://api.oceanengine.com/open_api/2/tools/clue/life/get/'
                : 'https://api.oceanengine.com/open_api/2/tools/clue/get/';
            $query = [
                'start_time' => $startTime,
                'end_time'   => $endTime,
                'page'       => max(1, $page),
                'page_size'  => min(100, max(1, $pageSize)),
            ];
            if ($cfg['advertiser_id'] !== '') {
                $query['advertiser_ids'] = json_encode([(int) $cfg['advertiser_id']]);
            }
            $resp = self::httpRequest('GET', $endpoint . '?' . http_build_query($query), null, [
                'Access-Token: ' . $cfg['access_token'],
            ]);
            if (!$resp['ok'] || (int) ($resp['json']['code'] ?? -1) !== 0) {
                return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '拉取失败')];
            }
            $rows = (array) ($resp['json']['data']['list'] ?? []);
        } elseif ($code === 'tencent') {
            if ($cfg['advertiser_id'] === '' || (int) $cfg['advertiser_id'] <= 0) {
                return ['ok' => false, 'message' => '腾讯广告拉取线索必须填写广告主 ID（account_id）'];
            }
            $query = [
                'access_token' => $cfg['access_token'],
                'timestamp'    => time(),
                'nonce'        => bin2hex(random_bytes(8)),
            ];
            $startTs = strtotime($startTime) ?: (time() - 86400);
            $endTs = strtotime($endTime) ?: time();
            if ($endTs <= $startTs) {
                $endTs = $startTs + 60;
            }
            $body = [
                'account_id' => (int) $cfg['advertiser_id'],
                'time_range' => [
                    'start_time' => $startTs,
                    'end_time'   => $endTs,
                    'time_type'  => 'TIME_TYPE_ACTION_TIME',
                ],
                'page'      => max(1, $page),
                'page_size' => min(200, max(1, $pageSize)),
            ];
            $resp = self::httpRequest(
                'POST',
                'https://api.e.qq.com/v1.3/lead_clues/get?' . http_build_query($query),
                $body
            );
            if (!$resp['ok'] || (int) ($resp['json']['code'] ?? -1) !== 0) {
                return ['ok' => false, 'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? '拉取失败')];
            }
            $rows = (array) ($resp['json']['data']['leads_info'] ?? []);
        } else {
            return ['ok' => false, 'message' => '该平台暂不支持主动拉取，请使用实时回调 Webhook'];
        }

        $imported = 0;
        $duplicate = 0;
        $failed = 0;
        foreach ($rows as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $lead = self::parseWebhookPayload($code, $raw);
            // 若配置了 AES 密钥且手机号看起来是加密密文，则自动解密
            if ($cfg['aes_key'] !== '' && $lead['phone'] !== '' && !preg_match('/^\d{7,15}$/', $lead['phone'])) {
                $plain = self::decryptAesGcm($lead['phone'], $cfg['aes_key']);
                if ($plain !== null) {
                    $lead['phone'] = preg_replace('/^\+?86(1[3-9]\d{9})$/', '$1', $plain) ?? $plain;
                }
            }
            try {
                $r = self::ingestLead($lead);
                if ($r['duplicate']) {
                    $duplicate++;
                } else {
                    $imported++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        return ['ok' => true, 'imported' => $imported, 'duplicate' => $duplicate, 'failed' => $failed];
    }

    /**
     * 转化回传（oCPC）：支持巨量引擎/巨量本地推、百度
     *
     * @return array{ok:bool,status:int,message:string}
     */
    public static function reportConversion(string $platform, array $params): array
    {
        $code = strtolower(trim($platform));
        $cfg = self::config($code);

        if ($code === 'oceanengine' || $code === 'douyin_local') {
            $callback = trim((string) ($params['callback'] ?? ''));
            $eventType = trim((string) ($params['event_type'] ?? 'valid_clue'));
            if ($callback === '') {
                return ['ok' => false, 'status' => 422, 'message' => '缺少巨量 click_id/callback 参数'];
            }
            $resp = self::httpRequest('POST', 'https://analytics.oceanengine.com/api/v2/conversion', [
                'event_type' => $eventType,
                'context'    => ['ad' => ['callback' => $callback]],
                'timestamp'  => (int) round(microtime(true) * 1000),
            ]);
            return [
                'ok'      => $resp['ok'] && (int) ($resp['json']['code'] ?? -1) === 0,
                'status'  => $resp['status'],
                'message' => (string) ($resp['json']['message'] ?? $resp['error'] ?? ''),
            ];
        }

        if ($code === 'baidu') {
            $logidUrl = trim((string) ($params['logid_url'] ?? ''));
            $token = trim((string) ($params['token'] ?? $cfg['access_token']));
            $newType = (int) ($params['new_type'] ?? 3); // 3 = 表单提交成功
            if ($logidUrl === '' || $token === '') {
                return ['ok' => false, 'status' => 422, 'message' => '缺少百度 logid_url（含 bd_vid）或转化 token'];
            }
            $resp = self::httpRequest('POST', 'https://ocpc.baidu.com/ocpcapi/api/uploadConvertData', [
                'token'           => $token,
                'conversionTypes' => [[
                    'logidUrl' => $logidUrl,
                    'newType'  => $newType,
                ]],
            ]);
            return [
                'ok'      => $resp['ok'] && (int) ($resp['json']['header']['status'] ?? -1) === 0,
                'status'  => $resp['status'],
                'message' => (string) ($resp['json']['header']['desc'] ?? $resp['error'] ?? ''),
            ];
        }

        return ['ok' => false, 'status' => 422, 'message' => '该平台暂未实现转化回传'];
    }

    private static function saveTokens(string $code, string $accessToken, string $refreshToken, int $expiresIn): void
    {
        Setting::set("ad_{$code}_access_token", $accessToken);
        if ($refreshToken !== '') {
            Setting::set("ad_{$code}_refresh_token", $refreshToken);
        }
        Setting::set("ad_{$code}_token_expires_at", (string) (time() + max(60, $expiresIn)));
        Setting::applyToConfig();
    }

    /**
     * @return array{ok:bool,status:int,json:?array,error:?string}
     */
    private static function httpRequest(string $method, string $url, ?array $jsonBody = null, array $headers = []): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'json' => null, 'error' => '服务器未启用 curl 扩展'];
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        ];
        if ($jsonBody !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($jsonBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json; charset=UTF-8';
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'status' => $status, 'json' => null, 'error' => $err ?: '请求失败'];
        }
        $decoded = json_decode((string) $raw, true);
        return [
            'ok'     => $status >= 200 && $status < 300,
            'status' => $status,
            'json'   => is_array($decoded) ? $decoded : null,
            'error'  => null,
        ];
    }
}
