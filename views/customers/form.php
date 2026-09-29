<?php
/**
 * 客资录入 / 编辑
 *
 * @var array|null $customer
 * @var array $errors
 * @var array $options
 * @var array $users
 */
$isEdit     = $customer !== null;
$action     = $isEdit ? url('/customers/' . $customer['id']) : url('/customers');
$canAssign  = \App\Support\Acl::can('customer.assign');
$dealAmountVal = $isEdit ? old('deal_amount', $customer['deal_amount'] ?? '') : '';

$val = static function (string $field, $default = '') use ($customer) {
    $old = old($field, null);
    if ($old !== null) {
        return $old;
    }
    return $customer[$field] ?? $default;
};
$err = static fn(string $field) => $errors[$field] ?? '';
?>
<div class="kit-page-head">
    <h1><?= $isEdit ? '编辑客资' : '录入客资' ?></h1>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e($isEdit ? url('/customers/' . $customer['id']) : url('/customers')) ?>">返回</a>
</div>

<?php if ($errors): ?>
    <div class="kit-alert kit-alert-error">表单校验未通过，请检查下方标记的字段。</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" data-ajax="redirect">
    <?= csrf_field() ?>
    <div class="kit-card">
        <div class="kit-card-head">客户基本信息</div>
        <div class="kit-card-body">
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>客户姓名 <span class="kit-req">*</span></label>
                    <input type="text" name="name" class="kit-form-control <?= $err('name') ? 'has-error' : '' ?>" value="<?= e($val('name')) ?>" required maxlength="60" type="text" name="name" class="<?= $err('name') ? 'has-error' : '' ?>" value="<?= e($val('name')) ?>" required maxlength="60">
                    <?php if ($err('name')): ?><div class="kit-form-error"><?= e($err('name')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>联系人</label>
                    <input class="kit-form-control" type="text" name="contact" value="<?= e($val('contact')) ?>" maxlength="50" type="text" name="contact" value="<?= e($val('contact')) ?>" maxlength="50">
                    <div class="kit-chart-tip">留空时默认与客户姓名一致</div>
                </div>
                <div class="kit-form-group">
                    <label>联系电话</label>
                    <input type="text" name="phone" class="kit-form-control <?= $err('phone') ? 'has-error' : '' ?>" value="<?= e($val('phone')) ?>" maxlength="20" type="text" name="phone" class="<?= $err('phone') ? 'has-error' : '' ?>" value="<?= e($val('phone')) ?>" maxlength="20">
                    <?php if ($err('phone')): ?><div class="kit-form-error"><?= e($err('phone')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>微信号</label>
                    <input class="kit-form-control" type="text" name="wechat" value="<?= e($val('wechat')) ?>" maxlength="50" type="text" name="wechat" value="<?= e($val('wechat')) ?>" maxlength="50">
                </div>
                <div class="kit-form-group">
                    <label>邮箱</label>
                    <input type="email" name="email" class="kit-form-control <?= $err('email') ? 'has-error' : '' ?>" value="<?= e($val('email')) ?>" maxlength="100" type="email" name="email" class="<?= $err('email') ? 'has-error' : '' ?>" value="<?= e($val('email')) ?>" maxlength="100">
                    <?php if ($err('email')): ?><div class="kit-form-error"><?= e($err('email')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>公司名称</label>
                    <input class="kit-form-control" type="text" name="company" value="<?= e($val('company')) ?>" maxlength="120" type="text" name="company" value="<?= e($val('company')) ?>" maxlength="120">
                </div>
                <div class="kit-form-group">
                    <label>所属行业</label>
                    <input class="kit-form-control" type="text" name="industry" list="industry-list" value="<?= e($val('industry')) ?>" maxlength="60" type="text" name="industry" list="industry-list" value="<?= e($val('industry')) ?>" maxlength="60">
                    <datalist id="industry-list">
                        <?php foreach ($options['industries'] as $item): ?>
                            <option value="<?= e($item) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="kit-form-group">
                    <label>所在区域</label>
                    <input class="kit-form-control" type="text" name="region" list="region-list" value="<?= e($val('region')) ?>" maxlength="60" type="text" name="region" list="region-list" value="<?= e($val('region')) ?>" maxlength="60">
                    <datalist id="region-list">
                        <?php foreach ($options['regions'] as $item): ?>
                            <option value="<?= e($item) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>
        </div>
    </div>

    <div class="kit-card">
        <div class="kit-card-head">客资属性</div>
        <div class="kit-card-body">
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>渠道来源</label>
                    <select class="kit-form-select" name="source" name="source">
                        <option value="">请选择</option>
                        <?php foreach ($options['channels'] as $channel): ?>
                            <option value="<?= e($channel) ?>" <?= (string) $val('source') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>客户意向</label>
                    <select class="kit-form-select" name="intent" name="intent">
                        <option value="">未评估</option>
                        <?php foreach ($options['intents'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('intent') === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>优先级</label>
                    <select class="kit-form-select" name="priority" name="priority">
                        <?php foreach ($options['priorities'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('priority', 'medium') === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>客户状态</label>
                    <select class="kit-form-select" name="status" <?= $isEdit ? '' : 'disabled' ?> name="status" <?= $isEdit ? '' : 'disabled' ?>>
                        <?php foreach ($options['statuses'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('status', $isEdit ? '' : 'new') === (string) $key ? 'selected' : '' ?>>
                                <?= e($meta['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <div class="kit-chart-tip">状态变更需符合流转规则，系统会自动校验</div>
                    <?php else: ?>
                        <div class="kit-chart-tip">新录入客资的初始状态由系统按归属自动判定</div>
                    <?php endif; ?>
                </div>

                <?php if ($canAssign): ?>
                    <div class="kit-form-group">
                        <label>分配跟进人</label>
                        <select class="kit-form-select" name="assigned_to" name="assigned_to">
                            <option value="">不分配（进入公海池）</option>
                            <?php foreach ($users as $id => $name): ?>
                                <option value="<?= (int) $id ?>" <?= (string) $val('assigned_to') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($isEdit && !empty($customer['owner_name'])): ?>
                            <div class="kit-chart-tip">当前跟进人：<?= e($customer['owner_name']) ?>（归属变更请在详情页操作）</div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="kit-form-group">
                        <label>分配跟进人</label>
                        <input class="kit-form-control" type="text" value="本人（<?= e($authUser['real_name']) ?>）" disabled type="text" value="本人（<?= e($authUser['real_name']) ?>）" disabled>
                        <div class="kit-chart-tip">没有分配权限的员工，录入的客资自动归属本人</div>
                    </div>
                <?php endif; ?>

                <?php if ($isEdit): ?>
                    <div class="kit-form-group">
                        <label>成交金额（元）</label>
                        <input class="kit-form-control" type="number" name="deal_amount" min="0" step="0.01"
                               value="<?= e($dealAmountVal !== null && $dealAmountVal !== '' ? number_format((float) $dealAmountVal, 2, '.', '') : '') ?>"
                               placeholder="已成交客资可填写，参与业绩金额统计">
                        <div class="kit-chart-tip">选填；清空保存即清除金额</div>
                    </div>
                <?php endif; ?>

                <div class="kit-form-group">
                    <label>下次跟进时间</label>
                    <input class="kit-form-control" type="datetime-local" name="next_follow_at"
                           value="<?= e(!empty($val('next_follow_at')) ? str_replace(' ', 'T', substr((string) $val('next_follow_at'), 0, 16)) : '') ?>" type="datetime-local" name="next_follow_at"
                           value="<?= e(!empty($val('next_follow_at')) ? str_replace(' ', 'T', substr((string) $val('next_follow_at'), 0, 16)) : '') ?>">
                </div>
            </div>

            <div class="kit-form-group kit-mt-4">
                <label>备注</label>
                <textarea class="kit-form-control" name="remark" maxlength="2000" placeholder="客户需求、沟通要点等" name="remark" maxlength="2000" placeholder="客户需求、沟通要点等"><?= e($val('remark')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="kit-d-flex kit-align-center kit-gap-2">
        <button type="submit" class="kit-btn kit-btn-primary"><?= $isEdit ? '保存修改' : '提交录入' ?></button>
        <a class="kit-btn" href="<?= e($isEdit ? url('/customers/' . $customer['id']) : url('/customers')) ?>">取消</a>
    </div>
</form>
