<?php
/**
 * 自定义字段管理列表
 *
 * @var array $fields
 * @var array $types
 * @var array $presets
 */
?>
<div class="kit-page-head">
    <h1>自定义字段</h1>
    <span class="kit-sub">全行业通用 · 动态扩展客户资料字段</span>
    <div class="kit-spacer"></div>
    <a class="kit-btn kit-btn-primary" href="<?= e(url('/custom-fields/create')) ?>">+ 新增字段</a>
</div>

<div class="kit-card">
    <div class="kit-card-head">
        <span>一键导入行业模板</span>
        <span class="kit-text-muted kit-ml-2">按行业快速添加常用字段，导入后仍可自由增删改</span>
    </div>
    <div class="kit-card-body">
        <div class="kit-d-flex kit-flex-wrap kit-gap-2">
            <?php foreach ($presets as $code => $preset): ?>
                <form method="post" action="<?= e(url('/custom-fields/preset')) ?>" class="kit-m-0"
                      data-confirm="确定导入「<?= e($preset['name']) ?>」的 <?= count($preset['fields']) ?> 个常用字段？已存在的同名字段会自动跳过。"
                      data-confirm-title="导入行业模板" data-confirm-ok="导入">
                    <?= csrf_field() ?>
                    <input type="hidden" name="preset" value="<?= e($code) ?>">
                    <button type="submit" class="kit-btn kit-btn-sm">
                        <?= e($preset['name']) ?>
                        <span class="kit-text-muted">（<?= count($preset['fields']) ?>）</span>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="kit-card">
    <div class="kit-card-head">
        <span>已配置的客户字段</span>
        <div class="kit-spacer"></div>
        <span class="kit-tag">共 <?= count($fields) ?> 个</span>
    </div>
    <?php if (!$fields): ?>
        <div class="kit-card-body">
            <div class="kit-text-muted">还没有配置任何自定义字段。你可以点击右上角「新增字段」，或在上方一键导入行业模板。</div>
        </div>
    <?php else: ?>
        <div class="kit-table-wrap">
            <table class="kit-table">
                <thead>
                <tr>
                    <th style="width:70px;">排序</th>
                    <th>字段名称</th>
                    <th>标识 Key</th>
                    <th>类型</th>
                    <th>选项 / 提示</th>
                    <th>必填</th>
                    <th>列表/导出显示</th>
                    <th>状态</th>
                    <th style="width:180px;">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($fields as $f): ?>
                    <?php
                    $opts = \App\Models\CustomField::parseOptions($f);
                    $typeLabel = $types[$f['field_type']] ?? $f['field_type'];
                    ?>
                    <tr>
                        <td><?= (int) $f['sort_order'] ?></td>
                        <td><strong><?= e($f['label']) ?></strong></td>
                        <td><code><?= e($f['field_key']) ?></code></td>
                        <td><span class="kit-badge"><?= e($typeLabel) ?></span></td>
                        <td class="kit-text-muted" style="max-width:260px;">
                            <?php if ($opts): ?>
                                <?= e(implode(' / ', $opts)) ?>
                            <?php elseif (!empty($f['placeholder'])): ?>
                                提示：<?= e($f['placeholder']) ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td><?= !empty($f['is_required']) ? '<span class="kit-badge kit-badge-danger">必填</span>' : '选填' ?></td>
                        <td><?= !empty($f['show_in_list']) ? '显示' : '仅详情' ?></td>
                        <td>
                            <?php if (!empty($f['status'])): ?>
                                <span class="kit-badge kit-badge-success">启用</span>
                            <?php else: ?>
                                <span class="kit-badge kit-badge-muted">停用</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="kit-d-flex kit-gap-1">
                                <a class="kit-btn kit-btn-xs" href="<?= e(url('/custom-fields/' . (int) $f['id'] . '/edit')) ?>">编辑</a>
                                <form method="post" action="<?= e(url('/custom-fields/' . (int) $f['id'] . '/toggle')) ?>" class="kit-m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="kit-btn kit-btn-xs"><?= !empty($f['status']) ? '停用' : '启用' ?></button>
                                </form>
                                <form method="post" action="<?= e(url('/custom-fields/' . (int) $f['id'] . '/delete')) ?>" class="kit-m-0"
                                      data-confirm="删除字段「<?= e($f['label']) ?>」会同步清空所有客户该字段的历史数据，确定删除？"
                                      data-confirm-title="删除自定义字段" data-confirm-ok="删除" data-confirm-danger>
                                    <?= csrf_field() ?>
                                    <button type="submit" class="kit-btn kit-btn-xs kit-btn-danger">删除</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
