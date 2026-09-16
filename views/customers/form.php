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

$val = static function (string $field, $default = '') use ($customer) {
    $old = old($field, null);
    if ($old !== null) {
        return $old;
    }
    return $customer[$field] ?? $default;
};
$err = static fn(string $field) => $errors[$field] ?? '';
?>
<div class="page-head">
    <h1><?= $isEdit ? '编辑客资' : '录入客资' ?></h1>
    <div class="spacer"></div>
    <a class="btn" href="<?= e($isEdit ? url('/customers/' . $customer['id']) : url('/customers')) ?>">返回</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">表单校验未通过，请检查下方标记的字段。</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" data-ajax="redirect">
    <?= csrf_field() ?>
    <div class="card">
        <div class="card-head">客户基本信息</div>
        <div class="card-body">
            <div class="form-grid">
                <div class="field">
                    <label>客户姓名 <span class="req">*</span></label>
                    <input type="text" name="name" class="<?= $err('name') ? 'has-error' : '' ?>" value="<?= e($val('name')) ?>" required maxlength="60">
                    <?php if ($err('name')): ?><div class="err"><?= e($err('name')) ?></div><?php endif; ?>
                </div>
                <div class="field">
                    <label>联系人</label>
                    <input type="text" name="contact" value="<?= e($val('contact')) ?>" maxlength="50">
                    <div class="tip">留空时默认与客户姓名一致</div>
                </div>
                <div class="field">
                    <label>联系电话</label>
                    <input type="text" name="phone" class="<?= $err('phone') ? 'has-error' : '' ?>" value="<?= e($val('phone')) ?>" maxlength="20">
                    <?php if ($err('phone')): ?><div class="err"><?= e($err('phone')) ?></div><?php endif; ?>
                </div>
                <div class="field">
                    <label>微信号</label>
                    <input type="text" name="wechat" value="<?= e($val('wechat')) ?>" maxlength="50">
                </div>
                <div class="field">
                    <label>邮箱</label>
                    <input type="email" name="email" class="<?= $err('email') ? 'has-error' : '' ?>" value="<?= e($val('email')) ?>" maxlength="100">
                    <?php if ($err('email')): ?><div class="err"><?= e($err('email')) ?></div><?php endif; ?>
                </div>
                <div class="field">
                    <label>公司名称</label>
                    <input type="text" name="company" value="<?= e($val('company')) ?>" maxlength="120">
                </div>
                <div class="field">
                    <label>所属行业</label>
                    <input type="text" name="industry" list="industry-list" value="<?= e($val('industry')) ?>" maxlength="60">
                    <datalist id="industry-list">
                        <?php foreach ($options['industries'] as $item): ?>
                            <option value="<?= e($item) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="field">
                    <label>所在区域</label>
                    <input type="text" name="region" list="region-list" value="<?= e($val('region')) ?>" maxlength="60">
                    <datalist id="region-list">
                        <?php foreach ($options['regions'] as $item): ?>
                            <option value="<?= e($item) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">客资属性</div>
        <div class="card-body">
            <div class="form-grid">
                <div class="field">
                    <label>渠道来源</label>
                    <select name="source">
                        <option value="">请选择</option>
                        <?php foreach ($options['channels'] as $channel): ?>
                            <option value="<?= e($channel) ?>" <?= (string) $val('source') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>客户意向</label>
                    <select name="intent">
                        <option value="">未评估</option>
                        <?php foreach ($options['intents'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('intent') === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>优先级</label>
                    <select name="priority">
                        <?php foreach ($options['priorities'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('priority', 'medium') === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>客户状态</label>
                    <select name="status" <?= $isEdit ? '' : 'disabled' ?>>
                        <?php foreach ($options['statuses'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (string) $val('status', $isEdit ? '' : 'new') === (string) $key ? 'selected' : '' ?>>
                                <?= e($meta['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <div class="tip">状态变更需符合流转规则，系统会自动校验</div>
                    <?php else: ?>
                        <div class="tip">新录入客资的初始状态由系统按归属自动判定</div>
                    <?php endif; ?>
                </div>

                <?php if ($canAssign): ?>
                    <div class="field">
                        <label>分配跟进人</label>
                        <select name="assigned_to">
                            <option value="">不分配（进入公海池）</option>
                            <?php foreach ($users as $id => $name): ?>
                                <option value="<?= (int) $id ?>" <?= (string) $val('assigned_to') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($isEdit && !empty($customer['owner_name'])): ?>
                            <div class="tip">当前跟进人：<?= e($customer['owner_name']) ?>（归属变更请在详情页操作）</div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="field">
                        <label>分配跟进人</label>
                        <input type="text" value="本人（<?= e($authUser['real_name']) ?>）" disabled>
                        <div class="tip">没有分配权限的员工，录入的客资自动归属本人</div>
                    </div>
                <?php endif; ?>

                <div class="field">
                    <label>下次跟进时间</label>
                    <input type="datetime-local" name="next_follow_at"
                           value="<?= e(!empty($val('next_follow_at')) ? str_replace(' ', 'T', substr((string) $val('next_follow_at'), 0, 16)) : '') ?>">
                </div>
            </div>

            <div class="field mt-16">
                <label>备注</label>
                <textarea name="remark" maxlength="2000" placeholder="客户需求、沟通要点等"><?= e($val('remark')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="flex">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? '保存修改' : '提交录入' ?></button>
        <a class="btn" href="<?= e($isEdit ? url('/customers/' . $customer['id']) : url('/customers')) ?>">取消</a>
    </div>
</form>
