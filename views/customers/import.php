<?php
/**
 * 批量导入客资
 *
 * @var array|null $report 导入结果报告（首次进入为 null）
 * @var array $users
 */
use App\Services\CustomerImportService;

$canAssign = \App\Support\Acl::can('customer.assign');
$oldMode = old('owner_mode', 'pool');
?>
<div class="kit-page-head">
    <h1>批量导入客资</h1>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/customers/import-template')) ?>">下载 CSV 模板</a>
    <a class="kit-btn" href="<?= e(url('/customers')) ?>">返回列表</a>
</div>

<?php if (is_array($report)): ?>
    <div class="kit-card" style="margin-bottom:16px">
        <div class="kit-card-head">
            <span>导入结果</span>
            <div class="kit-spacer"></div>
            <span class="kit-tag">成功 <?= (int) $report['imported'] ?> · 跳过 <?= (int) $report['skipped'] ?> · 失败 <?= (int) $report['failed'] ?></span>
        </div>
        <div class="kit-card-body kit-tight">
            <?php if (!empty($report['truncated'])): ?>
                <div class="kit-alert kit-alert-warning">
                    文件行数超过上限（<?= CustomerImportService::LIMIT_ROWS ?> 行），本次只处理前 <?= CustomerImportService::LIMIT_ROWS ?> 行，请分批导入。
                </div>
            <?php endif; ?>
            <?php if (!$report['failures']): ?>
                <div class="kit-alert kit-alert-success">全部导入成功，无跳过或失败记录。</div>
            <?php else: ?>
                <div class="kit-table-wrap" style="max-height:360px;overflow:auto">
                    <table class="kit-table">
                        <thead><tr><th style="width:70%">明细</th><th>结果</th></tr></thead>
                        <tbody>
                        <?php foreach ($report['failures'] as $line): ?>
                            <tr>
                                <td><?= e($line) ?></td>
                                <td>
                                    <?php if (str_contains($line, '已跳过')): ?>
                                        <span class="kit-badge kit-badge-neutral">跳过</span>
                                    <?php else: ?>
                                        <span class="kit-badge kit-badge-danger">失败</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card">
            <div class="kit-card-head">选择文件</div>
            <div class="kit-card-body">
                <form method="post" action="<?= e(url('/customers/import')) ?>" enctype="multipart/form-data" data-ajax="redirect">
                    <?= csrf_field() ?>
                    <div class="kit-form-group">
                        <label>CSV 文件 <span class="kit-req">*</span></label>
                        <input class="kit-form-control" type="file" name="file" accept=".csv,text/csv" required>
                        <div class="kit-chart-tip">
                            首行为表头，自动按「客户姓名 / 联系电话 / 公司…」等列名识别字段，顺序无关；
                            支持 UTF-8 与 GBK 编码，单次最多 <?= CustomerImportService::LIMIT_ROWS ?> 行、5MB。
                        </div>
                    </div>
                    <div class="kit-form-group">
                        <label>客资归属</label>
                        <select class="kit-form-select" name="owner_mode" <?= $canAssign ? '' : 'disabled' ?>>
                            <option value="pool" <?= $oldMode === 'pool' ? 'selected' : '' ?>>归入公海池（由员工自行领取）</option>
                            <?php if ($canAssign): ?>
                                <option value="user" <?= $oldMode === 'user' ? 'selected' : '' ?>>全部分配给指定员工</option>
                                <option value="column" <?= $oldMode === 'column' ? 'selected' : '' ?>>按文件「跟进人」列分配</option>
                            <?php endif; ?>
                        </select>
                        <?php if (!$canAssign): ?>
                            <div class="kit-chart-tip">您没有分配权限，导入的客资将归属您本人</div>
                            <input type="hidden" name="owner_mode" value="self">
                        <?php endif; ?>
                    </div>
                    <?php if ($canAssign): ?>
                        <div class="kit-form-group">
                            <label>指定员工（归属选「分配给指定员工」时生效）</label>
                            <select class="kit-form-select" name="assigned_to">
                                <option value="">请选择员工</option>
                                <?php foreach ($users as $id => $name): ?>
                                    <option value="<?= (int) $id ?>"><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="kit-btn kit-btn-primary">开始导入</button>
                </form>
            </div>
        </div>
    </div>

    <div>
        <div class="kit-card">
            <div class="kit-card-head">导入规则</div>
            <div class="kit-card-body">
                <div class="kit-desc">
                    <div class="kit-row-item kit-full"><span class="kit-k">必需列</span><span class="kit-v">客户姓名（其余列均可选）</span></div>
                    <div class="kit-row-item kit-full"><span class="kit-k">手机号查重</span><span class="kit-v">号码与文件内或系统内已有客资重复的行自动跳过，不会覆盖已有数据</span></div>
                    <div class="kit-row-item kit-full"><span class="kit-k">字典列</span><span class="kit-v">客户意向 / 优先级 / 状态可填显示名（如「A 高意向」「高」「已成交」）或代码（A / high / deal）</span></div>
                    <div class="kit-row-item kit-full"><span class="kit-k">跟进人列</span><span class="kit-v">仅归属方式为「按文件跟进人」时使用，必须是您可分配范围内的员工姓名</span></div>
                    <div class="kit-row-item kit-full"><span class="kit-k">成交金额</span><span class="kit-v">选填数字，仅状态为已成交的客资参与业绩金额统计</span></div>
                    <div class="kit-row-item kit-full"><span class="kit-k">失败处理</span><span class="kit-v">单行失败不影响其余行，导入后给出逐行明细报告</span></div>
                </div>
            </div>
        </div>
    </div>
</div>
