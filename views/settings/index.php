<?php
/**
 * 系统参数设置（需 system.setting 权限）
 */
$errors = take_errors();
$err = static function (string $key) use ($errors): ?string {
    return $errors[$key] ?? null;
};

$days  = (int) old('auto_recycle_days', config('business.auto_recycle_days', 15));
$limit = (int) old('claim_limit_per_day', config('business.claim_limit_per_day', 5));
?>
<div class="kit-page-head">
    <h1>系统参数</h1>
    <span class="kit-sub">业务规则调整后保存即生效，无需重启服务</span>
</div>

<div class="kit-card kit-max-w-640">
    <div class="kit-card-head">公海池规则</div>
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
            </div>
            <div class="kit-mt-4">
                <button class="kit-btn kit-btn-primary" type="submit">保存设置</button>
            </div>
        </form>
    </div>
</div>

<div class="kit-alert kit-alert-info kit-max-w-640 kit-mt-4">
    自动回收依赖定时任务：<code>php bin/auto-recycle.php</code>（建议 crontab 每日执行一次）；也可在「跟进提醒 - 自动回收预警」中手动触发。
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
        <?php endif; ?>

        <div class="kit-d-flex kit-gap-2 kit-mt-4 kit-flex-wrap">
            <form method="post" action="<?= e(url('/settings/update/check')) ?>" class="kit-m-0" data-ajax="redirect">
                <?= csrf_field() ?>
                <button class="kit-btn kit-btn-outline" type="submit">检查更新</button>
            </form>
            <?php if ($hasUpdate): ?>
                <form method="post" action="<?= e(url('/settings/update/apply')) ?>" class="kit-m-0"
                      data-ajax="redirect"
                      data-confirm="将自动备份数据库与旧代码，校验 SHA-256 后升级至 v<?= e($updInfo['latest'] ?? '') ?>。确定继续吗？"
                      data-confirm-title="执行在线更新"
                      data-confirm-ok="立即更新">
                    <?= csrf_field() ?>
                    <button class="kit-btn kit-btn-primary" type="submit">立即更新到 v<?= e($updInfo['latest'] ?? '') ?></button>
                </form>
            <?php endif; ?>
        </div>

        <div class="kit-chart-tip kit-mt-3">
            也可在服务器执行 <code>php bin/update.php --apply</code> 完成升级；建议将数据库与 AI 密钥放在 <code>config/config.local.php</code>（升级时永不覆盖）。
        </div>
    </div>
</div>
