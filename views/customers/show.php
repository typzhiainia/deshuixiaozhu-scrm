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
<div class="page-head" data-list-head>
    <h1><?= e($customer['name']) ?></h1>
    <?= badge('statuses', $customer['status']) ?>
    <?= badge('priorities', $customer['priority']) ?>
    <?php if ($customer['intent']): ?><?= badge('intents', $customer['intent']) ?><?php endif; ?>
    <span class="sub">#<?= $id ?></span>
    <div class="spacer"></div>
    <?php if ($canEdit): ?>
        <a class="btn" href="<?= e(url('/customers/' . $id . '/edit')) ?>">编辑资料</a>
    <?php endif; ?>
    <?php if (!$isPool && $canFollow): ?>
        <a class="btn btn-primary" href="#followup-form">新增跟进</a>
    <?php endif; ?>
    <?php if ($canDelete): ?>
        <form method="post" action="<?= e(url('/customers/' . $id . '/delete')) ?>" style="margin:0"
              data-confirm="确认删除该客资及其全部跟进记录？该操作不可恢复。"
              data-confirm-title="删除客资" data-confirm-ok="删除" data-confirm-danger>
            <?= csrf_field() ?>
            <button class="btn btn-danger" type="submit">删除</button>
        </form>
    <?php endif; ?>
</div>

<div data-list-results>
<?php if ($errors): ?>
    <div class="alert alert-error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>

<?php if (!$isPool && $noFollowDays !== null && $noFollowDays >= $stalledDays): ?>
    <div class="alert alert-warning">
        该客资已有 <strong><?= (int) $noFollowDays ?></strong> 天未跟进，超过 <?= $stalledDays ?> 天将可能被系统自动回收至公海池。
    </div>
<?php endif; ?>

<?php if ($isPool): ?>
    <div class="alert alert-info">
        该客资位于公海池，尚未分配跟进人。
        <?php if ($canClaim): ?>
            <form method="post" action="<?= e(url('/customers/' . $id . '/claim')) ?>" style="margin:0;display:inline"
                  data-ajax="list">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-primary" type="submit">立即领取</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="grid grid-side">
    <div>
        <div class="card">
            <div class="card-head">
                <span>客户资料</span>
                <div class="spacer"></div>
                <span class="tag">录入于 <?= e(substr((string) $customer['created_at'], 0, 16)) ?></span>
            </div>
            <div class="card-body">
                <div class="desc">
                    <?php
                    $detailArea   = area_label($customer['phone_province'] ?? null, $customer['phone_city'] ?? null);
                    $detailDetail = area_detail($customer['phone']);
                    ?>
                    <div class="row"><span class="k">联系人</span><span class="v"><?= e($customer['contact'] ?: '—') ?></span></div>
                    <div class="row">
                        <span class="k">联系电话</span>
                        <span class="v">
                            <?= e($customer['phone'] ?: '—') ?>
                            <?php if ($detailArea): ?>
                                <span class="area-tag"><?= e($detailArea) ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if ($detailArea): ?>
                        <div class="row">
                            <span class="k">号码归属地</span>
                            <span class="v"><?= e($detailArea) ?><?= $detailDetail ? ' <span class="text-muted">· ' . e($detailDetail) . '</span>' : '' ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="row"><span class="k">微信</span><span class="v"><?= e($customer['wechat'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">邮箱</span><span class="v"><?= e($customer['email'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">公司</span><span class="v"><?= e($customer['company'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">行业</span><span class="v"><?= e($customer['industry'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">区域</span><span class="v"><?= e($customer['region'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">渠道来源</span><span class="v"><?= e($customer['source'] ?: '—') ?></span></div>
                    <div class="row"><span class="k">跟进人</span>
                        <span class="v">
                            <?php if ($customer['owner_name']): ?>
                                <?= e($customer['owner_name']) ?>
                                <span class="text-muted">（<?= e($customer['department_name'] ?: '未分部门') ?>）</span>
                            <?php else: ?>
                                <span class="text-muted">公海池（未分配）</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="row"><span class="k">录入人</span><span class="v"><?= e($customer['creator_name'] ?? '—') ?></span></div>
                    <div class="row"><span class="k">最近跟进</span><span class="v"><?= e(human_time($customer['last_follow_at'])) ?>（共 <?= (int) $customer['follow_count'] ?> 次）</span></div>
                    <div class="row"><span class="k">下次跟进</span>
                        <span class="v <?= is_overdue($customer['next_follow_at']) ? 'text-danger' : '' ?>">
                            <?= e($customer['next_follow_at'] ? substr((string) $customer['next_follow_at'], 0, 16) : '—') ?>
                        </span>
                    </div>
                    <div class="row full"><span class="k">备注</span><span class="v"><?= nl2br(e($customer['remark'] ?: '—')) ?></span></div>
                </div>
            </div>
        </div>

        <?php if ($canFollow && !$isPool): ?>
            <div class="card" id="followup-form">
                <div class="card-head">新增跟进记录</div>
                <div class="card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/followups')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="form-grid">
                            <div class="field">
                                <label>跟进时间</label>
                                <input type="datetime-local" name="follow_at" value="<?= e(date('Y-m-d\TH:i')) ?>">
                            </div>
                            <div class="field">
                                <label>跟进方式</label>
                                <select name="follow_type">
                                    <?php foreach ($options['followTypes'] as $type): ?>
                                        <option value="<?= e($type) ?>"><?= e($type) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label>跟进后状态</label>
                                <select name="status_after">
                                    <option value="">保持当前（<?= e(config('business.statuses.' . $customer['status'] . '.label', $customer['status'])) ?>）</option>
                                    <?php foreach ($nextStatuses as $key): ?>
                                        <option value="<?= e($key) ?>"><?= e(config('business.statuses.' . $key . '.label', $key)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label>客户意向</label>
                                <select name="intent">
                                    <option value="">不更新</option>
                                    <?php foreach ($options['intents'] as $key => $meta): ?>
                                        <option value="<?= e($key) ?>" <?= (string) $customer['intent'] === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label>渠道来源</label>
                                <select name="source">
                                    <option value="">不更新</option>
                                    <?php foreach ($options['channels'] as $channel): ?>
                                        <option value="<?= e($channel) ?>" <?= (string) $customer['source'] === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label>下次跟进时间</label>
                                <input type="datetime-local" name="next_follow_at">
                            </div>
                            <div class="field full">
                                <label>跟进备注 <span class="req">*</span></label>
                                <textarea name="content" required minlength="2" placeholder="记录本次沟通要点、客户反馈、下一步计划"></textarea>
                            </div>
                            <div class="full">
                                <button type="submit" class="btn btn-primary">保存跟进记录</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-head">
                <span>跟进记录</span>
                <div class="spacer"></div>
                <span class="tag">共 <?= count($followups) ?> 条</span>
            </div>
            <div class="card-body">
                <?php if (!$followups): ?>
                    <div class="empty"><div class="big">📝</div>暂无跟进记录</div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($followups as $f): ?>
                            <div class="item <?= e(config('business.statuses.' . ($f['status_after'] ?? 'following') . '.tone', 'slate')) ?>">
                                <div class="head">
                                    <span class="who"><?= e($f['user_name'] ?? '—') ?></span>
                                    <span class="tag"><?= e($f['follow_type'] ?: '跟进') ?></span>
                                    <?php if ($f['status_after']): ?>
                                        <span class="text-muted">状态 →</span><?= badge('statuses', $f['status_after']) ?>
                                    <?php endif; ?>
                                    <?php if ($f['intent']): ?><?= badge('intents', $f['intent']) ?><?php endif; ?>
                                    <?php if ($f['source']): ?><span class="tag"><?= e($f['source']) ?></span><?php endif; ?>
                                    <div class="spacer"></div>
                                    <span class="when"><?= e(substr((string) $f['follow_at'], 0, 16)) ?> · <?= e(human_time($f['follow_at'])) ?></span>
                                    <?php if (\App\Support\Acl::can('followup.delete')): ?>
                                        <form method="post" action="<?= e(url('/followups/' . $f['id'] . '/delete')) ?>" style="margin:0"
                                              data-ajax="list"
                                              data-confirm="确认删除该跟进记录？" data-confirm-title="删除跟进记录"
                                              data-confirm-ok="删除" data-confirm-danger>
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-danger" type="submit">删除</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <div class="body"><?= nl2br(e($f['content'])) ?></div>
                                <?php if ($f['next_follow_at']): ?>
                                    <div class="when" style="margin-top:4px">下次跟进：<?= e(substr((string) $f['next_follow_at'], 0, 16)) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-head"><span>客户状态流转</span></div>
            <div class="card-body">
                <?php if (!$nextStatuses): ?>
                    <div class="text-muted" style="font-size:13px">当前状态（<?= e(config('business.statuses.' . $customer['status'] . '.label', $customer['status'])) ?>）没有可用的流转方向。</div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/customers/' . $id . '/status')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label>流转到</label>
                            <select name="status" required>
                                <?php foreach ($nextStatuses as $key): ?>
                                    <option value="<?= e($key) ?>"><?= e(config('business.statuses.' . $key . '.label', $key)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field mt-16">
                            <label>流转说明</label>
                            <input type="text" name="remark" maxlength="200" placeholder="选填，如：客户已签约 / 客户明确拒绝">
                        </div>
                        <button class="btn btn-primary btn-block mt-16" type="submit">提交流转</button>
                    </form>
                <?php endif; ?>

                <div class="divider"></div>
                <form method="post" action="<?= e(url('/customers/' . $id . '/priority')) ?>" data-ajax="list">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label>优先级</label>
                        <select name="priority" onchange="this.form.submit()">
                            <?php foreach ($options['priorities'] as $key => $meta): ?>
                                <option value="<?= e($key) ?>" <?= (string) $customer['priority'] === (string) $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="tip">选择后即刻生效</div>
                    </div>
                    <noscript><button class="btn btn-block mt-16" type="submit">保存优先级</button></noscript>
                </form>
            </div>
        </div>

        <?php if ($canAssign): ?>
            <div class="card">
                <div class="card-head"><span><?= $isPool ? '分配客资' : '转交客资' ?></span></div>
                <div class="card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/assign')) ?>" data-ajax="list">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label>分配给</label>
                            <select name="assigned_to" required>
                                <option value="">请选择员工</option>
                                <?php foreach ($users as $uid => $uname): ?>
                                    <option value="<?= (int) $uid ?>" <?= (int) $customer['assigned_to'] === (int) $uid ? 'disabled' : '' ?>>
                                        <?= e($uname) ?><?= (int) $customer['assigned_to'] === (int) $uid ? '（当前跟进人）' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="tip">分配后客资将进入「跟进中」，原跟进人将失去访问权限</div>
                        </div>
                        <div class="field mt-16">
                            <label>分配说明</label>
                            <input type="text" name="reason" maxlength="200" placeholder="选填，会记录到流转日志">
                        </div>
                        <button class="btn btn-primary btn-block mt-16" type="submit">确认<?= $isPool ? '分配' : '转交' ?></button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canRecycle && !$isPool): ?>
            <div class="card">
                <div class="card-head"><span>回收客资</span></div>
                <div class="card-body">
                    <form method="post" action="<?= e(url('/customers/' . $id . '/recycle')) ?>" data-ajax="redirect"
                          data-confirm="确认将该客资回收至公海池？" data-confirm-title="回收客资"
                          data-confirm-ok="回收" data-confirm-danger>
                        <?= csrf_field() ?>
                        <div class="field">
                            <label>回收原因</label>
                            <input type="text" name="reason" maxlength="200" placeholder="如：员工离职 / 长期未跟进">
                        </div>
                        <button class="btn btn-danger btn-block mt-16" type="submit">回收至公海池</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-head">
                <span>流转日志</span>
                <div class="spacer"></div>
                <span class="tag"><?= count($logs) ?> 条</span>
            </div>
            <div class="card-body" style="max-height:420px;overflow:auto">
                <?php if (!$logs): ?>
                    <div class="text-muted" style="font-size:13px">暂无日志</div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($logs as $log): ?>
                            <div class="item slate">
                                <div class="head">
                                    <span class="who"><?= e(\App\Models\ActivityLog::actionLabel($log['action'])) ?></span>
                                    <div class="spacer"></div>
                                    <span class="when"><?= e(substr((string) $log['created_at'], 0, 16)) ?></span>
                                </div>
                                <div class="body" style="font-size:12.5px">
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
