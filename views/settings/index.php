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

<div class="kit-card" style="max-width:640px">
    <div class="kit-card-head">公海池规则</div>
    <div class="kit-card-body">
        <form method="post" action="<?= e(url('/settings')) ?>" data-ajax="redirect">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>超期自动回收天数 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= $err('auto_recycle_days') ? 'has-error' : '' ?>"
                           type="number" name="auto_recycle_days" min="1" max="365"
                           value="<?= (int) $days ?>" required>
                    <div class="kit-chart-tip">客资超过该天数未跟进，将被自动回收至公海池（定时任务每日凌晨执行）</div>
                </div>
                <div class="kit-form-group">
                    <label>每日领取公海客资上限 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= $err('claim_limit_per_day') ? 'has-error' : '' ?>"
                           type="number" name="claim_limit_per_day" min="1" max="99"
                           value="<?= (int) $limit ?>" required>
                    <div class="kit-chart-tip">全公司默认值，员工管理中可按员工单独设置覆盖</div>
                </div>
            </div>
            <div style="margin-top:16px">
                <button class="kit-btn kit-btn-primary" type="submit">保存设置</button>
            </div>
        </form>
    </div>
</div>

<div class="kit-alert kit-alert-info" style="max-width:640px;margin-top:16px">
    自动回收依赖定时任务：<code>php bin/auto-recycle.php</code>（建议 crontab 每日执行一次）；也可在「跟进提醒 - 自动回收预警」中手动触发。
</div>
