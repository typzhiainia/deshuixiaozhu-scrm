<?php
/**
 * 重复客户检测与合并
 *
 * @var array $groups
 */
?>
<div class="kit-page-head">
    <h1>重复客户</h1>
    <span class="kit-sub">按手机号 / 微信号检测，共 <?= count($groups) ?> 组。合并会把被合并客户的跟进、日志、录音并入保留客户，并删除被合并客户。</span>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/customers')) ?>">返回客资列表</a>
</div>

<?php if (!$groups): ?>
    <div class="kit-card"><div class="kit-card-body"><div class="kit-empty"><div class="kit-big">🎉</div>没有发现重复客户</div></div></div>
<?php endif; ?>

<?php foreach ($groups as $g): ?>
    <div class="kit-card">
        <div class="kit-card-head">
            <span>相同<?= e($g['type']) ?>：<?= e($g['key']) ?></span>
            <div class="kit-spacer"></div>
            <span class="kit-tag"><?= count($g['items']) ?> 条</span>
        </div>
        <div class="kit-card-body kit-tight">
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead><tr>
                        <th>ID</th><th>客户</th><th>状态</th><th>跟进人</th><th>跟进次数</th><th>创建时间</th><th>合并</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($g['items'] as $row): ?>
                        <tr>
                            <td>#<?= (int) $row['id'] ?></td>
                            <td><a href="<?= e(url('/customers/' . (int) $row['id'])) ?>"><?= e($row['name']) ?></a>
                                <div class="kit-cell-sub"><?= e($row['company'] ?: '—') ?></div></td>
                            <td><?= badge('statuses', $row['status']) ?></td>
                            <td><?= e($row['owner_name'] ?: '公海池') ?></td>
                            <td><?= (int) $row['follow_count'] ?></td>
                            <td class="kit-nowrap"><?= e(substr((string) $row['created_at'], 0, 16)) ?></td>
                            <td>
                                <?php foreach ($g['items'] as $keep): if ((int) $keep['id'] === (int) $row['id']) { continue; } ?>
                                    <form method="post" action="<?= e(url('/customers/merge')) ?>" data-ajax data-confirm="确定把 #<?= (int) $row['id'] ?> 合并到 #<?= (int) $keep['id'] ?> 吗？#<?= (int) $row['id'] ?> 将被删除，此操作不可撤销。" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="secondary_id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="primary_id" value="<?= (int) $keep['id'] ?>">
                                        <button class="kit-btn kit-btn-sm" type="submit">并入 #<?= (int) $keep['id'] ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endforeach; ?>
