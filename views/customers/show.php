<?php
/**
 * 客资详情
 *
 * @var array $customer
 * @var array $followups
 * @var array $logs
 * @var array $nextStatuses
 * @var array $options
 * @var array $users
 */
$id          = (int) $customer['id'];
$canAssign   = \App\Support\Acl::can('customer.assign');
$canRecycle  = \App\Support\Acl::can('customer.recycle');
$canClaim    = \App\Support\Acl::can('customer.claim');
$canEdit     = \App\Support\Acl::canEditCustomer($customer);
$canFollow   = \App\Support\Acl::can('followup.create');
$canDelete   = \App\Support\Acl::can('customer.delete');
$isPool      = empty($customer['assigned_to']);
$stalledDays = (int) config('business.auto_recycle_days', 15);
$noFollowDays = days_since($customer['last_follow_at'] ?? $customer['assigned_at'] ?? $customer['created_at']);
$errors      = take_errors();
?>
<div class="kit-page-head" data-list-head>
    <h1><?= e($customer['name']) ?></h1>
    <?= badge('statuses', $customer['status']) ?>
    <?= badge('priorities', $customer['priority']) ?>
    <?php if ($customer['intent']): ?><?= badge('intents', $customer['intent']) ?><?php endif; ?>
    <span class="kit-sub">#<?= $id ?></span>
    <div class="kit-spacer"></div>
    <?php if ($canEdit): ?>
        <a class="kit-btn" href="<?= e(url('/customers/' . $id . '/edit')) ?>">编辑资料</a>
    <?php endif; ?>
    <?php if (!$isPool && $canFollow): ?>
        <a class="kit-btn kit-btn-primary" href="#followup-form">新增跟进</a>
    <?php endif; ?>
    <?php if ($canDelete): ?>
        <form method="post" action="<?= e(url('/customers/' . $id . '/delete')) ?>" class="kit-m-0"
              data-confirm="确认删除该客资及其全部跟进记录？该操作不可恢复。"
              data-confirm-title="删除客资" data-confirm-ok="删除" data-confirm-danger>
            <?= csrf_field() ?>
            <button class="kit-btn kit-btn-danger" type="submit">删除</button>
        </form>
    <?php endif; ?>
</div>

<div data-list-results>
<?php if ($errors): ?>
    <div class="kit-alert kit-alert-error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>

<?php if (!$isPool && $noFollowDays !== null && $noFollowDays >= $stalledDays): ?>
    <div class="kit-alert kit-alert-warning">
        该客资已有 <strong><?= (int) $noFollowDays ?></strong> 天未跟进，超过 <?= $stalledDays ?> 天将可能被系统自动回收至公海池。
    </div>
<?php endif; ?>

<?php if ($isPool): ?>
    <div class="kit-alert kit-alert-info">
        该客资位于公海池，尚未分配跟进人。
        <?php if ($canClaim): ?>
            <form method="post" action="<?= e(url('/customers/' . $id . '/claim')) ?>" class="kit-m-0 kit-d-inline"
                  data-ajax="list">
                <?= csrf_field() ?>
                <button class="kit-btn kit-btn-sm kit-btn-primary" type="submit">立即领取</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card">
            <div class="kit-card-head">
                <span>客户资料</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag">录入于 <?= e(substr((string) $customer['created_at'], 0, 16)) ?></span>
            </div>
            <div class="kit-card-body">
                <div class="kit-desc">
                    <?php
                    $detailArea   = area_label($customer['phone_province'] ?? null, $customer['phone_city'] ?? null);
                    $detailDetail = area_detail($customer['phone']);
                    ?>
                    <div class="kit-row-item"><span class="kit-k">联系人</span><span class="kit-v"><?= e($customer['contact'] ?: '—') ?></span></div>
                    <div class="kit-row-item">
                        <span class="kit-k">联系电话</span>
                        <span class="kit-v">
                            <?= e($customer['phone'] ?: '—') ?>
                            <?php if ($detailArea): ?>
                                <span class="kit-area-tag"><?= e($detailArea) ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if ($detailArea): ?>
                        <div class="kit-row-item">
                            <span class="kit-k">号码归属地</span>
                            <span class="kit-v"><?= e($detailArea) ?><?= $detailDetail ? ' <span class="kit-text-muted">· ' . e($detailDetail) . '</span>' : '' ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="kit-row-item"><span class="kit-k">微信</span><span class="kit-v"><?= e($customer['wechat'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">邮箱</span><span class="kit-v"><?= e($customer['email'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">公司</span><span class="kit-v"><?= e($customer['company'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">标签</span><span class="kit-v"><?php foreach (\App\Models\Customer::tagList($customer['tags'] ?? '') as $t): ?><a class="kit-badge" href="/customers?tag=<?= e(urlencode($t)) ?>"><?= e($t) ?></a> <?php endforeach; if (!\App\Models\Customer::tagList($customer['tags'] ?? '')) echo '—'; ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">行业</span><span class="kit-v"><?= e($customer['industry'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">区域</span><span class="kit-v"><?= e($customer['region'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">渠道来源</span><span class="kit-v"><?= e($customer['source'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">成交金额</span>
                        <span class="kit-v">
                            <?php if ($customer['deal_amount'] !== null && $customer['deal_amount'] !== ''): ?>
                                <strong>¥ <?= number_format((float) $customer['deal_amount'], 2) ?></strong>
                            <?php else: ?>
                                <span class="kit-text-muted">—</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="kit-row-item"><span class="kit-k">跟进人</span>
                        <span class="kit-v">
                            <?php if ($customer['owner_name']): ?>
                                <?= e($customer['owner_name']) ?>
                                <span class="kit-text-muted">（<?= e($customer['department_name'] ?: '未分部门') ?>）</span>
                            <?php else: ?>
                                <span class="kit-text-muted">公海池（未分配）</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="kit-row-item"><span class="kit-k">录入人</span><span class="kit-v"><?= e($customer['creator_name'] ?? '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">最近跟进</span><span class="kit-v"><?= e(human_time($customer['last_follow_at'])) ?>（共 <?= (int) $customer['follow_count'] ?> 次）</span></div>
                    <div class="kit-row-item"><span class="kit-k">下次跟进</span>
                        <span class="kit-v <?= is_overdue($customer['next_follow_at']) ? 'kit-text-danger' : '' ?>">
                            <?= e($customer['next_follow_at'] ? substr((string) $customer['next_follow_at'], 0, 16) : '—') ?>
                        </span>
                    </div>
                    <div class="kit-row-item kit-full"><span class="kit-k">备注</span><span class="kit-v"><?= nl2br(e($customer['remark'] ?: '—')) ?></span></div>
                    <?php if (!empty($customFields)): ?>
                        <?php foreach ($customFields as $cf): ?>
                            <?php
                            $fid = (int) $cf['id'];
                            $display = \App\Models\CustomField::formatValue($cf, $customValues[$fid] ?? '');
                            ?>
                            <div class="kit-row-item <?= ($cf['field_type'] ?? '') === 'textarea' ? 'kit-full' : '' ?>">
                                <span class="kit-k"><?= e($cf['label']) ?></span>
                                <span class="kit-v">
                                    <?php if ($display !== ''): ?>
                                        <?= ($cf['field_type'] ?? '') === 'textarea' ? nl2br(e($display)) : e($display) ?>
                                    <?php else: ?>
                                        <span class="kit-text-muted">—</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($canFollow && !$isPool): ?>
            <div class="kit-card" id="followup-form">
                <div class="kit-card-head">新增跟进记录</div>
                <div class="kit-card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/followups')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="kit-form-grid">
                            <div class="kit-form-group">
                                <label>跟进时间</label>
                                <input class="kit-form-control" type="datetime-local" name="follow_at" value="<?= e(date('Y-m-d\TH:i')) ?>">
                            </div>
                            <div class="kit-form-group">
                                <label>跟进方式</label>
                                <select class="kit-form-select" name="follow_type">
                                    <?php foreach ($options['followTypes'] as $type): ?>
                                        <option value="<?= e($type) ?>"><?= e($type) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="kit-form-group">
                                <label>跟进后状态</label>
                                <select class="kit-form-select" name="status_after">
                                    <option value="">保持当前（<?= e(config('business.statuses.' . $customer['status'] . '.label', $customer['status'])) ?>）</option>
                                    <?php foreach ($nextStatuses as $key): ?>
                                        <option value="<?= e($key) ?>"><?= e(config('business.statuses.' . $key . '.label', $key)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="kit-form-group">
                                <label>客户意向</label>
                                <select class="kit-form-select" name="intent">
                                    <option value="">不更新</option>
                                    <?php foreach ($options['intents'] as $key => $meta): ?>
                                        <option value="<?= e($key) ?>" <?= (string) $customer['intent'] === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="kit-form-group">
                                <label>渠道来源</label>
                                <select class="kit-form-select" name="source">
                                    <option value="">不更新</option>
                                    <?php foreach ($options['channels'] as $channel): ?>
                                        <option value="<?= e($channel) ?>" <?= (string) $customer['source'] === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="kit-form-group">
                                <label>下次跟进时间</label>
                                <input class="kit-form-control" type="datetime-local" name="next_follow_at">
                            </div>
                            <div class="kit-form-group kit-full">
                                <label>跟进备注 <span class="kit-req">*</span></label>
                                <div class="kit-quick-phrases" data-quick-phrases="#followup-content">
                                    <?php foreach (['电话未接通', '已加微信', '已发产品资料', '客户再考虑', '约下次跟进', '意向明确'] as $phrase): ?>
                                        <button type="button" class="kit-quick-phrase" data-phrase="<?= e($phrase) ?>"><?= e($phrase) ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <textarea class="kit-form-control" id="followup-content" name="content" required minlength="2" placeholder="记录本次沟通要点、客户反馈、下一步计划"></textarea>
                            </div>
                            <div class="kit-full">
                                <button type="submit" class="kit-btn kit-btn-primary">保存跟进记录</button>
                            </div>
                        </div>
                    </form>
                    <script>
                    (function () {
                        document.querySelectorAll('[data-quick-phrases]').forEach(function (box) {
                            var target = document.querySelector(box.getAttribute('data-quick-phrases'));
                            if (!target) return;
                            box.addEventListener('click', function (e) {
                                var btn = e.target.closest('[data-phrase]');
                                if (!btn) return;
                                var text = btn.getAttribute('data-phrase') || '';
                                target.value = target.value.trim() ? target.value.trim() + '；' + text : text;
                                target.focus();
                            });
                        });
                    })();
                    </script>
                </div>
            </div>
        <?php endif; ?>

        <div class="kit-card">
            <div class="kit-card-head">
                <span>跟进记录</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag">共 <?= count($followups) ?> 条</span>
            </div>
            <div class="kit-card-body">
                <?php if (!$followups): ?>
                    <div class="kit-empty"><div class="kit-big">📝</div>暂无跟进记录</div>
                <?php else: ?>
                    <div class="kit-timeline">
                        <?php foreach ($followups as $f): ?>
                            <div class="kit-item kit-<?= e(config('business.statuses.' . ($f['status_after'] ?? 'following') . '.tone', 'neutral')) ?>">
                                <div class="kit-head">
                                    <span class="kit-who"><?= e($f['user_name'] ?? '—') ?></span>
                                    <span class="kit-tag"><?= e($f['follow_type'] ?: '跟进') ?></span>
                                    <?php if ($f['status_after']): ?>
                                        <span class="kit-text-muted">状态 →</span><?= badge('statuses', $f['status_after']) ?>
                                    <?php endif; ?>
                                    <?php if ($f['intent']): ?><?= badge('intents', $f['intent']) ?><?php endif; ?>
                                    <?php if ($f['source']): ?><span class="kit-tag"><?= e($f['source']) ?></span><?php endif; ?>
                                    <div class="kit-spacer"></div>
                                    <span class="kit-when"><?= e(substr((string) $f['follow_at'], 0, 16)) ?> · <?= e(human_time($f['follow_at'])) ?></span>
                                    <?php if (\App\Support\Acl::can('followup.delete')): ?>
                                        <form method="post" action="<?= e(url('/followups/' . $f['id'] . '/delete')) ?>" class="kit-m-0"
                                              data-ajax="list"
                                              data-confirm="确认删除该跟进记录？" data-confirm-title="删除跟进记录"
                                              data-confirm-ok="删除" data-confirm-danger>
                                            <?= csrf_field() ?>
                                            <button class="kit-btn kit-btn-sm kit-btn-danger" type="submit">删除</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <div class="kit-body"><?= nl2br(e($f['content'])) ?></div>
                                <?php if ($f['next_follow_at']): ?>
                                    <div class="kit-when kit-mt-1">下次跟进：<?= e(substr((string) $f['next_follow_at'], 0, 16)) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="kit-card">
            <div class="kit-card-head">
                <span>通话录音</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag"><?= count($recordings) ?> 条</span>
            </div>
            <div class="kit-card-body kit-tight">
                <?php if (!$recordings): ?>
                    <div class="kit-text-muted kit-fs-sub">暂无通话录音</div>
                <?php else: ?>
                    <?php foreach ($recordings as $rec): ?>
                        <div class="kit-item kit-neutral kit-mb-3">
                            <div class="kit-head">
                                <span class="kit-who"><?= e($rec['phone'] ?: '未知号码') ?></span>
                                <span class="kit-tag"><?= e($rec['direction'] === 'inbound' ? '呼入' : '呼出') ?></span>
                                <div class="kit-spacer"></div>
                                <span class="kit-when"><?= e(substr((string) $rec['call_time'], 0, 16)) ?></span>
                            </div>
                            <div class="kit-body kit-mt-2">
                                <audio controls preload="none" class="kit-audio"
                                       src="<?= e(url('/recordings/' . $rec['id'] . '/audio')) ?>"></audio>
                            </div>
                            <div class="kit-when kit-mt-1">
                                <a href="<?= e(url('/recordings/' . $rec['id'])) ?>">查看详情 / 分析</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="kit-card">
            <div class="kit-card-head"><span>客户状态流转</span></div>
            <div class="kit-card-body">
                <?php if (!$nextStatuses): ?>
                    <div class="kit-text-muted kit-fs-sub">当前状态（<?= e(config('business.statuses.' . $customer['status'] . '.label', $customer['status'])) ?>）没有可用的流转方向。</div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/customers/' . $id . '/status')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="kit-form-group">
                            <label>流转到</label>
                            <select class="kit-form-select" name="status" required>
                                <?php foreach ($nextStatuses as $key): ?>
                                    <option value="<?= e($key) ?>"><?= e(config('business.statuses.' . $key . '.label', $key)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="kit-form-group kit-mt-4">
                            <label>流转说明</label>
                            <input class="kit-form-control" type="text" name="remark" maxlength="200" placeholder="选填，如：客户已签约 / 客户明确拒绝">
                        </div>
                        <?php if (in_array('deal', $nextStatuses, true)): ?>
                            <div class="kit-form-group">
                                <label>成交金额（元）</label>
                                <input class="kit-form-control" type="number" name="deal_amount" min="0" step="0.01" placeholder="流转到已成交时填写，选填">
                            </div>
                        <?php endif; ?>
                        <button class="kit-btn kit-btn-primary kit-btn-block kit-mt-4" type="submit">提交流转</button>
                    </form>
                <?php endif; ?>

                <div class="kit-divider"></div>
                <form method="post" action="<?= e(url('/customers/' . $id . '/priority')) ?>" data-ajax="list">
                    <?= csrf_field() ?>
                    <div class="kit-form-group">
                        <label>优先级</label>
                        <select class="kit-form-select" name="priority" onchange="this.form.submit()">
                            <?php foreach ($options['priorities'] as $key => $meta): ?>
                                <option value="<?= e($key) ?>" <?= (string) $customer['priority'] === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="kit-chart-tip">选择后即刻生效</div>
                    </div>
                    <noscript><button class="kit-btn kit-btn-block kit-mt-4" type="submit">保存优先级</button></noscript>
                </form>
            </div>
        </div>

        <?php if ($canAssign): ?>
            <div class="kit-card">
                <div class="kit-card-head"><span><?= $isPool ? '分配客资' : '转交客资' ?></span></div>
                <div class="kit-card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/assign')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="kit-form-group">
                            <label>分配给</label>
                            <select class="kit-form-select" name="assigned_to" required>
                                <option value="">请选择员工</option>
                                <?php foreach ($users as $uid => $uname): ?>
                                    <option value="<?= (int) $uid ?>" <?= (int) $customer['assigned_to'] === (int) $uid ? 'disabled' : '' ?>>
                                        <?= e($uname) ?><?= (int) $customer['assigned_to'] === (int) $uid ? '（当前跟进人）' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="kit-chart-tip">分配后客资将进入「跟进中」，原跟进人将失去访问权限</div>
                        </div>
                        <div class="kit-form-group kit-mt-4">
                            <label>分配说明</label>
                            <input class="kit-form-control" type="text" name="reason" maxlength="200" placeholder="选填，会记录到流转日志">
                        </div>
                        <button class="kit-btn kit-btn-primary kit-btn-block kit-mt-4" type="submit">确认<?= $isPool ? '分配' : '转交' ?></button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canRecycle && !$isPool): ?>
            <div class="kit-card">
                <div class="kit-card-head"><span>回收客资</span></div>
                <div class="kit-card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/recycle')) ?>" data-ajax="redirect"
                          data-confirm="确认将该客资回收至公海池？" data-confirm-title="回收客资"
                          data-confirm-ok="回收" data-confirm-danger>
                        <?= csrf_field() ?>
                        <div class="kit-form-group">
                            <label>回收原因</label>
                            <input class="kit-form-control" type="text" name="reason" maxlength="200" placeholder="如：员工离职 / 长期未跟进">
                        </div>
                        <button class="kit-btn kit-btn-danger kit-btn-block kit-mt-4" type="submit">回收至公海池</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="kit-card">
            <div class="kit-card-head">
                <span>流转日志</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag"><?= count($logs) ?> 条</span>
            </div>
            <div class="kit-card-body kit-scroll-y--lg">
                <?php if (!$logs): ?>
                    <div class="kit-text-muted kit-fs-sub">暂无日志</div>
                <?php else: ?>
                    <div class="kit-timeline">
                        <?php foreach ($logs as $log): ?>
                            <div class="kit-item kit-neutral">
                                <div class="kit-head">
                                    <span class="kit-who"><?= e(\App\Models\ActivityLog::actionLabel($log['action'])) ?></span>
                                    <div class="kit-spacer"></div>
                                    <span class="kit-when"><?= e(substr((string) $log['created_at'], 0, 16)) ?></span>
                                </div>
                                <div class="kit-body kit-fs-label">
                                    操作人：<?= e($log['operator_name'] ?: '系统') ?>
                                    <?php if ($log['from_user_name'] || $log['to_user_name']): ?>
                                        <br>归属：<?= e($log['from_user_name'] ?: '公海池') ?> → <?= e($log['to_user_name'] ?: '公海池') ?>
                                    <?php endif; ?>
                                    <?php if ($log['from_status'] || $log['to_status']): ?>
                                        <br>状态：<?= e(config('business.statuses.' . $log['from_status'] . '.label', $log['from_status'] ?: '—')) ?>
                                        → <?= e(config('business.statuses.' . $log['to_status'] . '.label', $log['to_status'] ?: '—')) ?>
                                    <?php endif; ?>
                                    <?php if ($log['reason']): ?>
                                        <br><?= e($log['reason']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</div>

<?php if (\App\Support\Acl::can('contract.view')): ?>
<div class="kit-card kit-mt-4">
    <div class="kit-card-head">
        <span>关联合同（<?= count($contracts ?? []) ?>）</span>
        <div class="kit-spacer"></div>
        <?php if (\App\Support\Acl::can('contract.manage')): ?>
            <a class="kit-btn kit-btn-sm kit-btn-primary" href="<?= e(url('/contracts/create', ['customer_id' => (int) $customer['id']])) ?>">+ 新建合同</a>
        <?php endif; ?>
    </div>
    <div class="kit-card-body kit-tight">
        <?php if (empty($contracts)): ?>
            <div class="kit-empty">暂无合同记录</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead><tr><th>合同</th><th>状态</th><th>总额</th><th>已回款</th><th>到期日期</th></tr></thead>
                    <tbody>
                    <?php foreach ($contracts as $ct): ?>
                        <tr>
                            <td><a href="<?= e(url('/contracts/' . (int) $ct['id'])) ?>"><?= e($ct['title']) ?></a><div class="kit-cell-sub kit-mono"><?= e($ct['contract_no']) ?></div></td>
                            <td><?= \App\Models\Contract::statusBadge((string) $ct['status']) ?></td>
                            <td class="kit-mono">¥<?= e(number_format((float) $ct['total_amount'], 2)) ?></td>
                            <td class="kit-mono">¥<?= e(number_format((float) $ct['paid_amount'], 2)) ?></td>
                            <td><?= e($ct['end_date'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
