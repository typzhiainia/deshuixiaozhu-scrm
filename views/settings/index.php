<?php
/**
 * 系统参数设置（需 system.setting 权限）
 */
$errors = take_errors();
$err = static function (string $key) use ($errors): ?string {
    return $errors[$key] ?? null;
};

$days          = (int) old('auto_recycle_days', config('business.auto_recycle_days', 15));
$limit         = (int) old('claim_limit_per_day', config('business.claim_limit_per_day', 5));
$firstFollow   = (int) old('first_follow_minutes', config('business.first_follow_minutes', 0));
$validCallSec  = (int) old('valid_call_seconds', config('business.valid_call_seconds', 30));
$maskPhone     = (int) old('mask_phone', config('business.mask_phone', 0));
$qcSensitive   = (string) old('qc_sensitive_words', config('business.qc_sensitive_words', ''));
$qcIntent      = (string) old('qc_intent_words', config('business.qc_intent_words', ''));
$assignMode    = (string) old('auto_assign_mode', config('business.auto_assign_mode', 'off'));
$assignUsers   = (string) old('auto_assign_users', config('business.auto_assign_users', ''));
$webhookSecret = (string) old('webhook_secret', config('business.webhook_secret', ''));
$notifyUrl     = (string) old('notify_webhook_url', config('business.notify_webhook_url', ''));
$notifyType    = (string) old('notify_webhook_type', config('business.notify_webhook_type', 'auto'));
?>
<div class="kit-page-head">
    <h1>系统参数</h1>
    <span class="kit-sub">业务规则调整后保存即生效，无需重启服务</span>
</div>

<div class="kit-card kit-max-w-640">
    <div class="kit-card-head">公海池与电销规则</div>
    <div class="kit-card-body">
        <form method="post" action="<?= e(url('/settings')) ?>" data-ajax="redirect">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>超期自动回收天数 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= $err('auto_recycle_days') ? 'is-invalid' : '' ?>"
                           type="number" name="auto_recycle_days" min="1" max="365"
                           value="<?= (int) $days ?>" required>
                    <div class="kit-chart-tip">客资超过该天数未跟进，将被自动回收至公海池（定时任务每日凌晨执行）</div>
                </div>
                <div class="kit-form-group">
                    <label>每日领取公海客资上限 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= $err('claim_limit_per_day') ? 'is-invalid' : '' ?>"
                           type="number" name="claim_limit_per_day" min="1" max="99"
                           value="<?= (int) $limit ?>" required>
                    <div class="kit-chart-tip">全公司默认值，员工管理中可按员工单独设置覆盖</div>
                </div>
                <div class="kit-form-group">
                    <label>新线索超时未首呼回收（分钟）</label>
                    <input class="kit-form-control" type="number" name="first_follow_minutes" min="0" max="10080"
                           value="<?= (int) $firstFollow ?>">
                    <div class="kit-chart-tip">0 表示关闭；如填 30，则分配后 30 分钟内无跟进自动回公海重派</div>
                </div>
                <div class="kit-form-group">
                    <label>有效通话时长阈值（秒）</label>
                    <input class="kit-form-control" type="number" name="valid_call_seconds" min="10" max="600"
                           value="<?= (int) $validCallSec ?>">
                    <div class="kit-chart-tip">用于统计报表中的「有效通话数」与「有效率」</div>
                </div>
                <div class="kit-form-group kit-full">
                    <label>防飞单：手机号脱敏显示</label>
                    <select class="kit-form-select" name="mask_phone">
                        <option value="0" <?= $maskPhone === 0 ? 'selected' : '' ?>>关闭（显示完整手机号）</option>
                        <option value="1" <?= $maskPhone === 1 ? 'selected' : '' ?>>开启（普通销售在列表看到 138****8001）</option>
                    </select>
                </div>
                <div class="kit-form-group kit-full">
                    <label>录音质检敏感词（逗号分隔）</label>
                    <input class="kit-form-control" type="text" name="qc_sensitive_words"
                           value="<?= e($qcSensitive) ?>" placeholder="例如：退费,投诉,加个人微信,私单">
                    <div class="kit-chart-tip">命中后记录日志并推送群机器人预警（无需 LLM）</div>
                </div>
                <div class="kit-form-group kit-full">
                    <label>录音意向关键词（逗号分隔）</label>
                    <input class="kit-form-control" type="text" name="qc_intent_words"
                           value="<?= e($qcIntent) ?>" placeholder="例如：报价,预算,合同,签约">
                    <div class="kit-chart-tip">命中后自动给关联客户打上对应标签</div>
                </div>
                <div class="kit-form-group">
                    <label>线索自动分配规则</label>
                    <select class="kit-form-select" name="auto_assign_mode">
                        <option value="off" <?= $assignMode === 'off' ? 'selected' : '' ?>>关闭（进公海池）</option>
                        <option value="round_robin" <?= $assignMode === 'round_robin' ? 'selected' : '' ?>>轮询分配</option>
                        <option value="least_load" <?= $assignMode === 'least_load' ? 'selected' : '' ?>>最少负载优先</option>
                        <option value="region" <?= $assignMode === 'region' ? 'selected' : '' ?>>按归属地匹配部门（未命中则轮询）</option>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>参与自动分配的员工 ID（选填）</label>
                    <input class="kit-form-control" type="text" name="auto_assign_users"
                           value="<?= e($assignUsers) ?>" placeholder="逗号分隔，留空=全部在职员工">
                </div>
                <div class="kit-form-group kit-full">
                    <label>外部线索 Webhook 密钥（<code>POST /api/webhooks/leads</code>）</label>
                    <input class="kit-form-control" type="text" name="webhook_secret"
                           value="<?= e($webhookSecret) ?>" placeholder="留空表示关闭；调用时传 X-Webhook-Secret 请求头">
                </div>
                <div class="kit-form-group kit-full">
                    <label>群机器人通知 Webhook 地址（企微 / 钉钉 / 飞书）</label>
                    <input class="kit-form-control" type="text" name="notify_webhook_url"
                           value="<?= e($notifyUrl) ?>" placeholder="https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=...">
                </div>
                <div class="kit-form-group">
                    <label>机器人类型</label>
                    <select class="kit-form-select" name="notify_webhook_type">
                        <option value="auto" <?= $notifyType === 'auto' ? 'selected' : '' ?>>自动识别</option>
                        <option value="wecom" <?= $notifyType === 'wecom' ? 'selected' : '' ?>>企业微信</option>
                        <option value="dingtalk" <?= $notifyType === 'dingtalk' ? 'selected' : '' ?>>钉钉</option>
                        <option value="feishu" <?= $notifyType === 'feishu' ? 'selected' : '' ?>>飞书</option>
                    </select>
                </div>
            </div>
            <div class="kit-mt-4">
                <button class="kit-btn kit-btn-primary" type="submit">保存设置</button>
            </div>
        </form>
    </div>
</div>

<div class="kit-alert kit-alert-info kit-max-w-640 kit-mt-4">
    <div style="min-width:0">自动回收依赖定时任务：<code>php bin/auto-recycle.php</code>（建议 crontab 每日执行一次）；也可在「跟进提醒 - 自动回收预警」中手动触发。</div>
</div>

<?php
$curVer = $currentVersion ?? \App\Support\Updater::currentVersion();
$updServer = $updateServer ?? (string) config('updates.server', \App\Support\Updater::DEFAULT_SERVER);
$updProduct = $updateProduct ?? (string) config('updates.product', \App\Support\Updater::DEFAULT_PRODUCT);
$updInfo = isset($updateInfo) && is_array($updateInfo) ? $updateInfo : null;
$hasUpdate = $updInfo && !empty($updInfo['has_update']);
?>
<div class="kit-card kit-max-w-640 kit-mt-4">
    <div class="kit-card-head">版本与在线更新</div>
    <div class="kit-card-body">
        <div class="kit-chart-tip">
            当前版本：<strong>v<?= e($curVer) ?></strong>
            · 更新中心：<code><?= e($updServer) ?></code>
            · 产品标识：<code><?= e($updProduct) ?></code>
        </div>

        <?php if ($updInfo): ?>
            <div class="kit-mt-3 kit-alert <?= $hasUpdate ? 'kit-alert-warning' : 'kit-alert-info' ?>">
                <div style="min-width:0;flex:1">
                <?php if (!empty($updInfo['no_release'])): ?>
                    更新中心暂无可用发布版本（检查于 <?= e($updInfo['checked_at'] ?? '') ?>）。
                <?php elseif ($hasUpdate): ?>
                    <div>
                        <strong>发现新版本 v<?= e($updInfo['latest'] ?? '') ?></strong>
                        <?php if (!empty($updInfo['bytes'])): ?>
                            · <?= e(round(((int) $updInfo['bytes']) / 1024, 1)) ?> KiB
                        <?php endif; ?>
                        <?php if (!empty($updInfo['published_at'])): ?>
                            · <?= e(substr((string) $updInfo['published_at'], 0, 16)) ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($updInfo['notes'])): ?>
                        <pre class="kit-mt-2" style="white-space:pre-wrap;margin:6px 0 0;font-family:inherit;font-size:inherit;"><?= e($updInfo['notes']) ?></pre>
                    <?php endif; ?>
                <?php else: ?>
                    当前已是最新版本 v<?= e($updInfo['current'] ?? $curVer) ?>（检查于 <?= e($updInfo['checked_at'] ?? '') ?>）。
                <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="kit-d-flex kit-gap-2 kit-mt-4 kit-flex-wrap">
            <?php $curSource = (string) ($updInfo['source'] ?? \App\Support\Updater::SOURCE_OFFICIAL); ?>
            <form method="post" action="<?= e(url('/settings/update/check')) ?>" class="kit-m-0 kit-d-flex kit-gap-2 kit-flex-wrap" data-ajax="redirect">
                <?= csrf_field() ?>
                <select class="kit-form-select kit-w-auto" name="source" aria-label="更新源">
                    <option value="official" <?= $curSource === 'official' ? 'selected' : '' ?>>官方更新中心</option>
                    <option value="github" <?= $curSource === 'github' ? 'selected' : '' ?>>GitHub Release</option>
                </select>
                <button class="kit-btn kit-btn-outline" type="submit">检查更新</button>
            </form>
            <?php if ($hasUpdate): ?>
                <form method="post" action="<?= e(url('/settings/update/apply')) ?>" class="kit-m-0"
                      data-ajax="redirect"
                      data-confirm="将自动备份数据库与旧代码，校验 SHA-256 后升级至 v<?= e($updInfo['latest'] ?? '') ?>。确定继续吗？"
                      data-confirm-title="执行在线更新"
                      data-confirm-ok="立即更新">
                    <?= csrf_field() ?>
                    <input type="hidden" name="source" value="<?= e($curSource) ?>">
                    <button class="kit-btn kit-btn-primary" type="submit">立即更新到 v<?= e($updInfo['latest'] ?? '') ?></button>
                </form>
            <?php endif; ?>
        </div>

        <div class="kit-chart-tip kit-mt-3">
            也可在服务器执行 <code>php bin/update.php --apply</code> 完成升级；建议将数据库与 AI 密钥放在 <code>config/config.local.php</code>（升级时永不覆盖）。
        </div>
    </div>
</div>

<?php if (\App\Support\Installer::hasDemoData()): ?>
<div class="kit-card kit-max-w-640 kit-mt-4">
    <div class="kit-card-head">演示数据</div>
    <div class="kit-card-body">
        <div class="kit-chart-tip">
            检测到当前系统中仍存在安装时生成的演示账号或演示客资。正式投入使用前，可一键清除（仅删除演示账号及演示客资/跟进/日志，<strong>不会影响您的管理员账号和正式录入的数据</strong>）。清除后登录页的演示账号提示将自动隐藏。
        </div>
        <div class="kit-mt-3">
            <form method="post" action="<?= e(url('/settings/clear-demo')) ?>" class="kit-m-0"
                  data-ajax="redirect"
                  data-confirm="将永久删除演示账号（manager01/02、sales01–04）及所有演示客资和关联跟进记录，不影响管理员账号与正式数据。确定清除吗？"
                  data-confirm-title="清除演示数据"
                  data-confirm-ok="确认清除"
                  data-confirm-danger>
                <?= csrf_field() ?>
                <button class="kit-btn kit-btn-danger" type="submit">清除演示数据</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$appMeta = [
    'version_code' => max(1, \App\Support\Updater::versionCode(\App\Support\Updater::currentVersion())),
    'version_name' => \App\Support\Updater::currentVersion(),
    'apk_url'      => '',
    'notes'        => '',
    'updated_at'   => '',
];
$appMetaFile = BASE_PATH . '/storage/app/latest.json';
if (is_file($appMetaFile)) {
    $decodedApp = json_decode((string) file_get_contents($appMetaFile), true);
    if (is_array($decodedApp)) {
        $appMeta = array_merge($appMeta, $decodedApp);
    }
}
?>
<div class="kit-card kit-max-w-640 kit-mt-4">
    <div class="kit-card-head">安卓 App 版本与 APK 同步</div>
    <div class="kit-card-body">
        <div class="kit-chart-tip">
            在此直接上传打包好的 <code>.apk</code> 或填写下载地址，系统会自动写入 <code>storage/app/latest.json</code>；手机端点击「检查 App 更新」将通过 <code>/api/app/version</code> 获取最新安装包。
        </div>
        <form method="post" action="<?= e(url('/settings/app-release')) ?>" enctype="multipart/form-data" class="kit-mt-3">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>版本序号（version_code，须大于手机已装版本；建议按 主*10000+次*100+修订 计算，如 1.0.1 → 10001）</label>
                    <input class="kit-form-control" type="number" min="1" name="version_code" value="<?= (int) $appMeta['version_code'] ?>" required>
                </div>
                <div class="kit-form-group">
                    <label>版本号（version_name）</label>
                    <input class="kit-form-control" type="text" name="version_name" value="<?= e((string) $appMeta['version_name']) ?>" placeholder="例如 1.0.1" required>
                </div>
                <div class="kit-form-group kit-full">
                    <label>上传 APK 文件（可选，保存至 <code>public/downloads/crm-rec.apk</code>）</label>
                    <input class="kit-form-control" type="file" name="apk_file" accept=".apk">
                </div>
                <div class="kit-form-group kit-full">
                    <label>APK 下载地址（上传文件后自动生成，也可手动填写直链）</label>
                    <input class="kit-form-control" type="text" name="apk_url" value="<?= e((string) $appMeta['apk_url']) ?>" placeholder="https://scrm.centos.club/downloads/crm-rec.apk">
                </div>
                <div class="kit-form-group kit-full">
                    <label>更新说明</label>
                    <textarea class="kit-form-control" name="notes" rows="2" placeholder="本版本更新内容"><?= e((string) $appMeta['notes']) ?></textarea>
                </div>
                <div class="kit-full">
                    <button class="kit-btn kit-btn-primary" type="submit">保存并同步 App 版本</button>
                    <?php if (!empty($appMeta['updated_at'])): ?>
                        <span class="kit-text-muted kit-fs-sub" style="margin-left:.5rem">最近更新：<?= e((string) $appMeta['updated_at']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </form>
        <form method="post" action="<?= e(url('/settings/app-release/sync-github')) ?>" class="kit-mt-3" data-ajax="redirect">
            <?= csrf_field() ?>
            <button class="kit-btn kit-btn-outline" type="submit">从 GitHub Release 一键同步最新 APK</button>
        </form>
    </div>
</div>

<?php $adPlatforms = $adPlatforms ?? \App\Services\AdPlatformService::overview(); ?>
<div class="kit-card kit-max-w-640 kit-mt-4">
    <div class="kit-card-head">广告平台线索接入（巨量 / 百度 / 腾讯 / 快手）</div>
    <div class="kit-card-body">
        <div class="kit-chart-tip kit-mb-3">
            填入对应平台的开发者 <strong>AppID / Secret</strong> 并勾选启用，将回调地址配置到广告平台后台即可自动接收线索（自动查重、识别归属地、按规则分配并推送群通知）。
        </div>
        <form method="post" action="<?= e(url('/settings/ad-platforms')) ?>">
            <?= csrf_field() ?>
            <?php foreach ($adPlatforms as $code => $meta): $cfg = $meta['config']; ?>
                <div style="border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:12px 14px;margin-bottom:12px">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px">
                        <strong><?= e($meta['label']) ?></strong>
                        <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer">
                            <input type="checkbox" name="ad_<?= e($code) ?>_enabled" value="1" <?= !empty($cfg['enabled']) ? 'checked' : '' ?>>
                            <span>启用</span>
                        </label>
                    </div>
                    <div class="kit-chart-tip" style="margin-bottom:8px">
                        回调地址：<code>POST <?= e($meta['callback_path']) ?></code>（支持 <code>X-Webhook-Secret</code> 或 <code>?secret=</code> 校验；留空则沿用全局 <code>webhook_secret</code>）
                    </div>
                    <div class="kit-form-grid">
                        <div class="kit-form-group">
                            <label>AppID / ClientID</label>
                            <input class="kit-form-control" type="text" name="ad_<?= e($code) ?>_app_id" value="<?= e((string) $cfg['app_id']) ?>" placeholder="开发者 AppID">
                        </div>
                        <div class="kit-form-group">
                            <label>AppSecret / ClientSecret</label>
                            <input class="kit-form-control" type="password" name="ad_<?= e($code) ?>_app_secret" value="" placeholder="<?= $cfg['app_secret'] !== '' ? '已配置（留空保持不变）' : '开发者 Secret' ?>">
                        </div>
                        <div class="kit-form-group">
                            <label>广告主 / 账户 ID（拉取线索必填）</label>
                            <input class="kit-form-control" type="text" name="ad_<?= e($code) ?>_advertiser_id" value="<?= e((string) $cfg['advertiser_id']) ?>" placeholder="advertiser_id / account_id">
                        </div>
                        <div class="kit-form-group">
                            <label>AccessToken（选填）</label>
                            <input class="kit-form-control" type="password" name="ad_<?= e($code) ?>_access_token" value="" placeholder="<?= $cfg['access_token'] !== '' ? '已配置（留空保持不变）' : '用于主动拉取或回传转化' ?>">
                        </div>
                        <div class="kit-form-group">
                            <label>RefreshToken（选填）</label>
                            <input class="kit-form-control" type="password" name="ad_<?= e($code) ?>_refresh_token" value="" placeholder="<?= $cfg['refresh_token'] !== '' ? '已配置（留空保持不变）' : '用于自动续期 Token' ?>">
                        </div>
                        <div class="kit-form-group">
                            <label>AES-256-GCM 密钥（巨量选填）</label>
                            <input class="kit-form-control" type="password" name="ad_<?= e($code) ?>_aes_key" value="" placeholder="<?= $cfg['aes_key'] !== '' ? '已配置（留空保持不变）' : 'Base64 编码的 32 字节密钥' ?>">
                        </div>
                        <div class="kit-form-group kit-full">
                            <label>回调密钥（选填）</label>
                            <input class="kit-form-control" type="password" name="ad_<?= e($code) ?>_callback_secret" value="" placeholder="<?= $cfg['callback_secret'] !== '' ? '已配置（留空保持不变）' : '留空则使用全局 webhook_secret' ?>">
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <button class="kit-btn kit-btn-primary" type="submit">保存广告平台配置</button>
        </form>
    </div>
</div>
