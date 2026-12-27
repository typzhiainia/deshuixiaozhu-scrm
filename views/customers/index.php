<?php
/**
 * 客资列表
 *
 * @var array $items
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array $filters
 * @var array $statusSummary
 * @var array $options
 * @var array $users
 * @var array $departments
 */
$canAssign   = \App\Support\Acl::can('customer.assign');
$canClaim    = \App\Support\Acl::can('customer.claim');
$canExport   = \App\Support\Acl::can('customer.export');
$canImport   = \App\Support\Acl::can('customer.import');
$canRecycle  = \App\Support\Acl::can('customer.recycle');
$canCreate   = \App\Support\Acl::can('customer.create');
$canFollow   = \App\Support\Acl::can('followup.create');
$canBulk     = $canAssign || $canRecycle || \App\Support\Acl::canAny(['customer.edit', 'customer.delete']);
$baseQuery  = query_string($filters);
$summaryTotal = array_sum($statusSummary);
?>
<div class="kit-page-head" data-list-head>
    <h1>客资管理</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条符合条件 · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?><?php if ($areaIdentified > 0): ?> · 已识别号码归属地 <?= (int) $areaIdentified ?> 条<?php endif; ?></span>
    <div class="kit-spacer"></div>
    <?php if ($canExport): ?>
        <a class="kit-btn" href="<?= e(url('/customers/export', $baseQuery)) ?>">导出 CSV</a>
    <?php endif; ?>
    <?php if (\App\Support\Acl::can('customer.merge')): ?>
        <a class="kit-btn" href="<?= e(url('/customers/duplicates')) ?>">重复客户</a>
    <?php endif; ?>
    <?php if ($canImport): ?>
        <a class="kit-btn" href="<?= e(url('/customers/import')) ?>">批量导入</a>
    <?php endif; ?>
    <?php if ($canCreate): ?>
        <a class="kit-btn kit-btn-primary" href="<?= e(url('/customers/create')) ?>">+ 录入客资</a>
    <?php endif; ?>
</div>

<div class="kit-card kit-mb-4" data-list-chips>
    <div class="kit-card-body kit-toolbar-bar">
        <a class="kit-btn kit-btn-sm <?= empty($filters['status']) ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_diff_key($baseQuery, ['status' => 1]))) ?>">
            全部 <span class="<?= empty($filters['status']) ? '' : 'kit-text-muted' ?>"><?= (int) $summaryTotal ?></span>
        </a>
        <?php foreach ($options['statuses'] as $key => $meta): ?>
            <a class="kit-btn kit-btn-sm <?= ($filters['status'] ?? '') === $key ? 'kit-btn-primary' : '' ?>"
               href="<?= e(url('/customers', array_merge($baseQuery, ['status' => $key]))) ?>">
                <?= e($meta['label']) ?> <span class="<?= ($filters['status'] ?? '') === $key ? '' : 'kit-text-muted' ?>"><?= (int) ($statusSummary[$key] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
        <div class="kit-spacer"></div>
        <span class="kit-chip-divider" aria-hidden="true"></span>
        <a class="kit-btn kit-btn-sm <?= ($filters['scope'] ?? '') === 'mine' ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'mine']))) ?>">只看我的</a>
        <a class="kit-btn kit-btn-sm <?= ($filters['scope'] ?? '') === 'stalled' ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'stalled']))) ?>">超期未跟进</a>
    </div>
</div>

<?php
$hasMoreFilters = !empty($filters['tag'])
    || !empty($filters['intent'])
    || !empty($filters['department_id'])
    || !empty($filters['province'])
    || !empty($filters['city'])
    || !empty($filters['created_from'])
    || !empty($filters['created_to'])
    || !empty($filters['next_from'])
    || !empty($filters['next_to']);
?>
<form class="kit-filter-bar kit-filter-compact" method="get" action="<?= e(url('/customers')) ?>" data-autosubmit id="customer-filter-form">
    <div class="kit-filter-row">
        <div class="kit-f-item kit-grow">
            <label>关键字</label>
            <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="姓名 / 电话 / 公司 / 微信">
        </div>
        <div class="kit-f-item">
            <label>优先级</label>
            <select class="kit-form-select" name="priority">
                <option value="">全部</option>
                <?php foreach ($options['priorities'] as $key => $meta): ?>
                    <option value="<?= e($key) ?>" <?= ($filters['priority'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>渠道来源</label>
            <select class="kit-form-select" name="source">
                <option value="">全部</option>
                <?php foreach ($options['channels'] as $channel): ?>
                    <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>跟进人</label>
            <select class="kit-form-select" name="assigned_to">
                <option value="">全部</option>
                <?php if (\App\Support\Acl::canViewPool()): ?><option value="none" <?= ($filters['assigned_to'] ?? '') === 'none' ? 'selected' : '' ?>>（未分配 / 公海）</option><?php endif; ?>
                <?php foreach ($users as $id => $name): ?>
                    <option value="<?= (int) $id ?>" <?= (string) ($filters['assigned_to'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>排序</label>
            <select class="kit-form-select" name="sort">
                <?php
                $sorts = [
                    'id_desc'       => '最新录入',
                    'updated_desc'  => '最近更新',
                    'next_asc'      => '即将跟进',
                    'follow_asc'    => '最久未跟进',
                    'priority_desc' => '优先级最高',
                    'created_asc'   => '最早录入',
                ];
                foreach ($sorts as $key => $label):
                    ?>
                    <option value="<?= e($key) ?>" <?= ($filters['sort'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-actions">
            <?php /* 隐藏的提交按钮：条件变化即自动刷新，这里只为保留「回车提交」与无脚本兜底 */ ?>
            <button type="submit" class="kit-visually-hidden">查询</button>
            <button type="button" class="kit-btn" data-filter-toggle aria-expanded="<?= $hasMoreFilters ? 'true' : 'false' ?>" aria-controls="customer-filter-more">
                <?= $hasMoreFilters ? '收起筛选 ▴' : '更多筛选 ▾' ?>
            </button>
            <a class="kit-btn" href="<?= e(url('/customers')) ?>">清空</a>
        </div>
    </div>

    <div class="kit-filter-more" id="customer-filter-more" <?= $hasMoreFilters ? '' : 'hidden' ?>>
        <div class="kit-f-item">
            <label>标签</label>
            <input class="kit-form-control" type="text" name="tag" list="tag-filter-list" value="<?= e($filters['tag'] ?? '') ?>" placeholder="按标签筛选">
            <datalist id="tag-filter-list">
                <?php foreach (array_keys(\App\Models\Customer::popularTags()) as $t): ?>
                    <option value="<?= e($t) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>
        <div class="kit-f-item">
            <label>客户意向</label>
            <select class="kit-form-select" name="intent">
                <option value="">全部</option>
                <?php foreach ($options['intents'] as $key => $meta): ?>
                    <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($departments): ?>
            <div class="kit-f-item">
                <label>所属部门</label>
                <select class="kit-form-select" name="department_id">
                    <option value="">全部</option>
                    <?php foreach ($departments as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($provinceStats): ?>
            <div class="kit-f-item">
                <label>归属地省份</label>
                <select class="kit-form-select" name="province" data-area-province>
                    <option value="">全部</option>
                    <?php foreach (array_keys($provinceStats) as $province): ?>
                        <option value="<?= e($province) ?>" <?= ($filters['province'] ?? '') === (string) $province ? 'selected' : '' ?>><?= e($province) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="kit-f-item">
                <label>归属地城市</label>
                <select class="kit-form-select" name="city" data-area-city data-area-from="province" title="请先选择省份">
                    <option value="">全部</option>
                    <?php foreach ($cityStats as $province => $cities): ?>
                        <optgroup label="<?= e($province) ?>" data-area-group="<?= e($province) ?>">
                            <?php foreach (array_keys($cities) as $city): ?>
                                <option value="<?= e($city) ?>" data-area-group="<?= e($province) ?>" <?= ($filters['city'] ?? '') === (string) $city ? 'selected' : '' ?>><?= e($city) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="kit-f-item">
            <label>录入日期起</label>
            <input class="kit-form-control" type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>">
        </div>
        <div class="kit-f-item">
            <label>录入日期止</label>
            <input class="kit-form-control" type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>">
        </div>
        <div class="kit-f-item">
            <label>下次跟进起</label>
            <input class="kit-form-control" type="date" name="next_from" value="<?= e($filters['next_from'] ?? '') ?>">
        </div>
        <div class="kit-f-item">
            <label>下次跟进止</label>
            <input class="kit-form-control" type="date" name="next_to" value="<?= e($filters['next_to'] ?? '') ?>">
        </div>
    </div>

    <input type="hidden" name="status" value="<?= e($filters['status'] ?? '') ?>">
    <input type="hidden" name="scope" value="<?= e($filters['scope'] ?? '') ?>">
</form>
<script>
(function () {
    var btn = document.querySelector('[data-filter-toggle]');
    var more = document.getElementById('customer-filter-more');
    if (!btn || !more) return;
    btn.addEventListener('click', function () {
        var open = more.hidden;
        more.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.textContent = open ? '收起筛选 ▴' : '更多筛选 ▾';
    });
})();
</script>

<?php if ($canBulk && $items): ?>
<form id="bulk-form" class="kit-card kit-mb-4" method="post"
      action="<?= e(url('/customers/batch')) ?>" data-ajax="list">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e(url('/customers', $baseQuery)) ?>">
    <div class="kit-card-body kit-toolbar-bar">
        <span class="kit-text-muted kit-fs-sub">批量操作（先在下方勾选客资）</span>
        <select class="kit-form-select kit-w-auto" name="action" required>
            <option value="">选择动作</option>
            <?php if ($canAssign): ?><option value="assign">分配给员工</option><?php endif; ?>
            <?php if ($canRecycle): ?><option value="recycle">回收至公海池</option><?php endif; ?>
            <option value="status">调整状态</option>
            <option value="priority">调整优先级</option>
        </select>
        <?php if ($canAssign): ?>
            <select class="kit-form-select kit-w-auto" name="assigned_to" data-bulk-field="assign" hidden>
                <option value="">分配给…</option>
                <?php foreach ($users as $id => $name): ?>
                    <option value="<?= (int) $id ?>"><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select class="kit-form-select kit-w-auto" name="status" data-bulk-field="status" hidden>
            <option value="">改为状态…</option>
            <?php foreach ($options['statuses'] as $key => $meta): ?>
                <?php if ($key === 'pool') { continue; } ?>
                <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="kit-form-select kit-w-auto" name="priority" data-bulk-field="priority" hidden>
            <option value="">改为优先级…</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <input class="kit-form-control kit-w-180" type="text" name="reason" maxlength="200" placeholder="操作说明（选填）">
        <button type="submit" class="kit-btn kit-btn-primary"
                data-confirm="确认对勾选的客资执行批量操作？将逐条校验并保留失败明细。">执行</button>
    </div>
</form>
<script>
(function () {
    var form = document.getElementById('bulk-form');
    if (!form) return;
    var action = form.querySelector('select[name="action"]');
    if (!action) return;
    var sync = function () {
        var v = action.value;
        form.querySelectorAll('[data-bulk-field]').forEach(function (el) {
            var show = el.getAttribute('data-bulk-field') === v;
            el.hidden = !show;
            el.disabled = !show;
        });
    };
    action.addEventListener('change', sync);
    sync();
})();
</script>
<?php endif; ?>

<div class="kit-card" data-list-results>
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">📇</div>没有符合条件的客资</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <?php if ($canBulk): ?>
                            <th class="kit-nowrap kit-w-check"><input type="checkbox" data-check-all=".js-bulk-check" title="全选本页"></th>
                        <?php endif; ?>
                        <th class="kit-nowrap kit-col-grow">客户</th>
                        <th class="kit-nowrap">联系方式</th>
                        <th class="kit-nowrap">来源 / 意向</th>
                        <th class="kit-nowrap">状态 / 优先级</th>
                        <th class="kit-nowrap">跟进人</th>
                        <th class="kit-nowrap">跟进时间</th>
                        <?php if (!empty($listCustomFields)): ?>
                            <?php foreach ($listCustomFields as $cf): ?>
                                <th class="kit-nowrap"><?= e($cf['label']) ?></th>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <th class="kit-nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <?php if ($canBulk): ?>
                                <td class="kit-nowrap">
                                    <input type="checkbox" class="js-bulk-check" form="bulk-form" name="ids[]" value="<?= (int) $row['id'] ?>">
                                </td>
                            <?php endif; ?>
                            <td class="kit-col-grow">
                                <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                <div class="kit-cell-sub"><?= e($row['company'] ?: '—') ?> · #<?= (int) $row['id'] ?></div>
                                <?php foreach (array_slice(\App\Models\Customer::tagList($row['tags'] ?? ''), 0, 3) as $t): ?><span class="kit-badge"><?= e($t) ?></span> <?php endforeach; ?>
                            </td>
                            <td class="kit-nowrap">
                                <div><?= e($row['phone'] ? mask_phone($row['phone']) : '—') ?></div>
                                <?php $rowArea = area_label($row['phone_province'] ?? null, $row['phone_city'] ?? null); ?>
                                <?php if ($rowArea): ?>
                                    <div class="kit-cell-sub">
                                        <span class="kit-area-tag" title="<?= e(area_detail($row['phone']) ?? '') ?>"><?= e($rowArea) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['wechat'])): ?>
                                    <div class="kit-cell-sub">微信 <?= e($row['wechat']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap">
                                <div><span class="kit-tag"><?= e($row['source'] ?: '未填写') ?></span></div>
                                <div class="kit-cell-sub"><?= badge('intents', $row['intent']) ?></div>
                            </td>
                            <td class="kit-nowrap">
                                <div><?= badge('statuses', $row['status']) ?></div>
                                <div class="kit-cell-sub"><?= badge('priorities', $row['priority']) ?></div>
                            </td>
                            <td class="kit-nowrap">
                                <?php if ($row['owner_name']): ?>
                                    <?= e($row['owner_name']) ?>
                                    <div class="kit-cell-sub"><?= e($row['department_name'] ?: '') ?></div>
                                <?php else: ?>
                                    <span class="kit-text-muted">公海池</span>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap">
                                <div class="<?= is_overdue($row['next_follow_at']) ? 'kit-text-danger' : 'kit-text-muted' ?>">
                                    下次：<?= e($row['next_follow_at'] ? substr((string) $row['next_follow_at'], 0, 16) : '—') ?>
                                </div>
                                <div class="kit-cell-sub">最近：<?= e(human_time($row['last_follow_at'])) ?></div>
                            </td>
                            <?php if (!empty($listCustomFields)): ?>
                                <?php $cid = (int) $row['id']; ?>
                                <?php foreach ($listCustomFields as $cf): ?>
                                    <?php $cfDisplay = \App\Models\CustomField::formatValue($cf, $listCustomValues[$cid][(int) $cf['id']] ?? ''); ?>
                                    <td class="kit-nowrap"><?= $cfDisplay !== '' ? e($cfDisplay) : '<span class="kit-text-muted">—</span>' ?></td>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <td class="kit-nowrap">
                                <div class="kit-actions">
                                    <a class="kit-btn kit-btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">详情</a>
                                    <?php if ($row['assigned_to'] && $canFollow): ?>
                                        <button type="button" class="kit-btn kit-btn-sm"
                                                data-quick-follow="<?= e(url('/customers/' . $row['id'] . '/followups')) ?>"
                                                data-quick-follow-name="<?= e($row['name']) ?>">跟进</button>
                                    <?php elseif (!$row['assigned_to'] && $canClaim): ?>
                                        <form method="post" action="<?= e(url('/customers/' . $row['id'] . '/claim')) ?>"
                                              class="kit-m-0" data-ajax="list">
                                            <?= csrf_field() ?>
                                            <button class="kit-btn kit-btn-sm kit-btn-primary" type="submit">领取</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= paginate_links((int) $page, (int) $pages, $baseQuery) ?>
        <?php endif; ?>
    </div>
</div>

<div class="kit-modal-backdrop" id="quick-follow-modal" hidden>
    <div class="kit-modal" role="dialog" aria-modal="true" aria-labelledby="quick-follow-title">
        <div class="kit-modal-head">
            <span id="quick-follow-title">快捷写跟进</span>
            <button type="button" class="kit-btn kit-btn-sm" data-quick-follow-close aria-label="关闭">✕</button>
        </div>
        <div class="kit-modal-body">
            <form method="post" id="quick-follow-form" action="" data-ajax="list">
                <?= csrf_field() ?>
                <div class="kit-form-group kit-mb-3">
                    <label>跟进方式</label>
                    <select class="kit-form-select" name="follow_type">
                        <?php foreach (($options['followTypes'] ?? ['电话', '微信', '上门', '其他']) as $type): ?>
                            <option value="<?= e($type) ?>"><?= e($type) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group kit-mb-3">
                    <label>跟进备注 <span class="kit-req">*</span></label>
                    <div class="kit-quick-phrases" id="quick-follow-phrases">
                        <?php foreach (['电话未接通', '已加微信', '已发产品资料', '客户再考虑', '约下次跟进', '意向明确'] as $phrase): ?>
                            <button type="button" class="kit-quick-phrase" data-phrase="<?= e($phrase) ?>"><?= e($phrase) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <textarea class="kit-form-control" id="quick-follow-content" name="content" rows="3" required minlength="2" placeholder="记录本次沟通要点"></textarea>
                </div>
                <div class="kit-form-group">
                    <label>下次跟进时间</label>
                    <input class="kit-form-control" type="datetime-local" name="next_follow_at">
                </div>
                <div class="kit-modal-foot">
                    <button type="button" class="kit-btn" data-quick-follow-close>取消</button>
                    <button type="submit" class="kit-btn kit-btn-primary">保存跟进</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('quick-follow-modal');
    var form = document.getElementById('quick-follow-form');
    var title = document.getElementById('quick-follow-title');
    var textarea = document.getElementById('quick-follow-content');
    if (!modal || !form) return;
    var close = function () { modal.hidden = true; };
    document.addEventListener('click', function (e) {
        var openBtn = e.target.closest('[data-quick-follow]');
        if (openBtn) {
            form.reset();
            form.setAttribute('action', openBtn.getAttribute('data-quick-follow'));
            title.textContent = '快捷写跟进 · ' + (openBtn.getAttribute('data-quick-follow-name') || '');
            modal.hidden = false;
            textarea.focus();
            return;
        }
        if (e.target.closest('[data-quick-follow-close]') || e.target === modal) {
            close();
            return;
        }
        var phraseBtn = e.target.closest('#quick-follow-phrases [data-phrase]');
        if (phraseBtn) {
            var text = phraseBtn.getAttribute('data-phrase') || '';
            textarea.value = textarea.value.trim() ? textarea.value.trim() + '；' + text : text;
            textarea.focus();
        }
    });
    form.addEventListener('submit', function () {
        setTimeout(close, 150);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) close();
    });
})();
</script>
