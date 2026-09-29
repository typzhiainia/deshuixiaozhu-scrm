<?php
/**
 * 跟进提醒中心
 *
 * @var array $dueToday
 * @var int $dueTodayCount
 * @var array $overdue
 * @var int $overdueCount
 * @var array $stalled
 * @var int $stalledDays
 */
?>
<div class="kit-page-head">
    <h1>跟进提醒</h1>
    <span class="kit-sub">今日待跟进 <?= (int) $dueTodayCount ?> 条 · 已逾期 <?= (int) $overdueCount ?> 条 · 回收预警 <?= count($stalled) ?> 条</span>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/customers', ['next_to' => today(), 'sort' => 'next_asc'])) ?>">在客资列表中查看</a>
</div>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card">
            <div class="kit-card-head">
                <span>今日待跟进</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag"><?= (int) $dueTodayCount ?> 条</span>
            </div>
            <div class="kit-card-body kit-tight">
                <?php if (!$dueToday): ?>
                    <div class="kit-empty"><div class="kit-big">🎉</div>今天没有计划跟进的客资</div>
                <?php else: ?>
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <thead>
                            <tr>
                                <th class="kit-col-grow">客户</th>
                                <th class="kit-nowrap">状态</th>
                                <th class="kit-nowrap">优先级</th>
                                <th class="kit-nowrap">跟进人</th>
                                <th class="kit-nowrap">计划时间</th>
                                <th class="kit-nowrap"></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dueToday as $row): ?>
                                <tr>
                                    <td class="kit-col-grow">
                                        <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                        <div class="kit-cell-sub"><?= e($row['phone'] ?: ($row['company'] ?: '—')) ?></div>
                                    </td>
                                    <td><?= badge('statuses', $row['status']) ?></td>
                                    <td><?= badge('priorities', $row['priority']) ?></td>
                                    <td class="kit-nowrap"><?= e($row['owner_name'] ?: '—') ?></td>
                                    <td class="kit-nowrap kit-text-muted"><?= e(substr((string) $row['next_follow_at'], 0, 16)) ?></td>
                                    <td><a class="kit-btn kit-btn-sm kit-btn-primary" href="<?= e(url('/customers/' . $row['id'])) ?>#followup-form">去跟进</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="kit-card">
            <div class="kit-card-head">
                <span>已逾期未跟进</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag"><?= (int) $overdueCount ?> 条</span>
            </div>
            <div class="kit-card-body kit-tight">
                <?php if (!$overdue): ?>
                    <div class="kit-empty"><div class="kit-big">✅</div>没有逾期客资</div>
                <?php else: ?>
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <thead>
                            <tr>
                                <th class="kit-col-grow">客户</th>
                                <th class="kit-nowrap">状态</th>
                                <th class="kit-nowrap">跟进人</th>
                                <th class="kit-nowrap">计划时间</th>
                                <th class="kit-nowrap">逾期</th>
                                <th class="kit-nowrap"></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($overdue as $row): ?>
                                <?php $lateDays = $row['next_follow_at'] ? max(1, (int) floor((time() - strtotime((string) $row['next_follow_at'])) / 86400)) : 0; ?>
                                <tr>
                                    <td class="kit-col-grow">
                                        <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                        <div class="kit-cell-sub"><?= e($row['phone'] ?: ($row['company'] ?: '—')) ?></div>
                                    </td>
                                    <td><?= badge('statuses', $row['status']) ?></td>
                                    <td class="kit-nowrap"><?= e($row['owner_name'] ?: '—') ?></td>
                                    <td class="kit-nowrap"><?= e(substr((string) $row['next_follow_at'], 0, 16)) ?></td>
                                    <td class="kit-nowrap kit-text-danger">逾期 <?= (int) $lateDays ?> 天</td>
                                    <td><a class="kit-btn kit-btn-sm kit-btn-primary" href="<?= e(url('/customers/' . $row['id'])) ?>#followup-form">去跟进</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="kit-card">
            <div class="kit-card-head">
                <span>自动回收预警</span>
                <div class="kit-spacer"></div>
                <span class="kit-tag">超过 <?= (int) $stalledDays ?> 天未跟进将回收至公海</span>
            </div>
            <div class="kit-card-body kit-tight">
                <?php if (!$stalled): ?>
                    <div class="kit-empty" style="padding:32px">全部客资均在有效跟进中 👍</div>
                <?php else: ?>
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <tbody>
                            <?php foreach ($stalled as $row): ?>
                                <?php
                                $ref = $row['last_follow_at'] ?? $row['assigned_at'] ?? $row['created_at'];
                                $noFollowDays = days_since($ref);
                                $left = $noFollowDays === null ? $stalledDays : $stalledDays - $noFollowDays;
                                ?>
                                <tr>
                                    <td>
                                        <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                        <div class="kit-cell-sub">跟进人：<?= e($row['owner_name'] ?? '—') ?> · 已 <?= (int) $noFollowDays ?> 天未跟进</div>
                                    </td>
                                    <td class="kit-nowrap <?= $left <= 3 ? 'kit-text-danger' : 'kit-text-muted' ?>">
                                        <?= $left <= 0 ? '即将回收' : '剩 ' . (int) $left . ' 天' ?>
                                    </td>
                                    <td><a class="kit-btn kit-btn-sm kit-btn-ghost" href="<?= e(url('/customers/' . $row['id'])) ?>#followup-form">去跟进</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="kit-alert kit-alert-info">
            提示：在客资详情页填写「下次跟进时间」后，该客资会自动出现在本页的对应清单中。
            回收预警的客资如需保留，请及时新增跟进记录。
        </div>
    </div>
</div>
