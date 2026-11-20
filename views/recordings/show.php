<?php
/**
 * 通话录音详情
 *
 * @var array $recording
 * @var array|null $analysis
 * @var bool $canAnalyze
 * @var bool $canDelete
 */
$duration = (int) $recording['duration'];
$directionLabels = ['inbound' => '呼入', 'outbound' => '呼出'];
$sentimentLabels = ['positive' => '积极', 'neutral' => '中性', 'negative' => '消极'];
?>
<div class="kit-page-head" data-list-head>
    <h1>录音详情 #<?= (int) $recording['id'] ?></h1>
    <?= \App\Models\CallRecording::statusBadge($recording['status']) ?>
    <?php if (!empty($recording['customer_id'])): ?>
        <span class="kit-sub">
            <a href="<?= e(url('/customers/' . $recording['customer_id'])) ?>"><?= e($recording['customer_name']) ?></a>
        </span>
    <?php endif; ?>
    <div class="kit-spacer"></div>
    <?php if ($canAnalyze): ?>
        <form method="post" action="<?= e(url('/recordings/' . $recording['id'] . '/analyze')) ?>" style="margin:0" data-ajax="redirect">
            <?= csrf_field() ?>
            <button class="kit-btn kit-btn-primary" type="submit">AI 分析</button>
        </form>
    <?php endif; ?>
    <?php if ($canDelete): ?>
        <form method="post" action="<?= e(url('/recordings/' . $recording['id'] . '/delete')) ?>" style="margin:0"
              data-confirm="确认删除该录音？录音文件将一并删除。" data-confirm-title="删除录音"
              data-confirm-ok="删除" data-confirm-danger>
            <?= csrf_field() ?>
            <button class="kit-btn kit-btn-danger" type="submit">删除</button>
        </form>
    <?php endif; ?>
    <a class="kit-btn" href="<?= e(url('/recordings')) ?>">返回列表</a>
</div>

<?php if (!empty($recording['error'])): ?>
    <div class="kit-alert kit-alert-error"><?= e($recording['error']) ?></div>
<?php endif; ?>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card">
            <div class="kit-card-head"><span>通话信息</span></div>
            <div class="kit-card-body">
                <div class="kit-desc">
                    <div class="kit-row-item"><span class="kit-k">客户</span>
                        <span class="kit-v">
                            <?php if (!empty($recording['customer_id'])): ?>
                                <a href="<?= e(url('/customers/' . $recording['customer_id'])) ?>"><?= e($recording['customer_name']) ?></a>
                                <span class="kit-text-muted">（<?= e($recording['customer_company'] ?: '未填公司') ?>）</span>
                            <?php else: ?>
                                <span class="kit-text-muted">未关联客资</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="kit-row-item"><span class="kit-k">号码</span><span class="kit-v"><?= e($recording['phone'] ?: '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">方向</span><span class="kit-v"><?= e($directionLabels[$recording['direction']] ?? $recording['direction']) ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">通话时间</span><span class="kit-v"><?= e($recording['call_time']) ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">时长</span>
                        <span class="kit-v"><?= sprintf('%02d:%02d', intdiv($duration, 60), $duration % 60) ?></span>
                    </div>
                    <div class="kit-row-item"><span class="kit-k">上传人</span><span class="kit-v"><?= e($recording['user_name'] ?? '—') ?></span></div>
                    <div class="kit-row-item"><span class="kit-k">生成跟进</span>
                        <span class="kit-v">
                            <?php if (!empty($recording['followup_id'])): ?>
                                #<?= (int) $recording['followup_id'] ?>
                                <a href="<?= e(url('/followups', ['customer_id' => $recording['customer_id']])) ?>">查看跟进</a>
                            <?php else: ?>
                                <span class="kit-text-muted">未生成</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="kit-card">
            <div class="kit-card-head"><span>录音播放</span></div>
            <div class="kit-card-body">
                <audio controls preload="none" style="width:100%"
                       src="<?= e(url('/recordings/' . $recording['id'] . '/audio')) ?>"></audio>
            </div>
        </div>

        <div class="kit-card">
            <div class="kit-card-head"><span>转写文本</span></div>
            <div class="kit-card-body">
                <?php if (empty($recording['transcript'])): ?>
                    <div class="kit-text-muted">暂无转写文本，可通过 App 端接口推送 transcript 后再分析。</div>
                <?php else: ?>
                    <div style="white-space:pre-wrap"><?= e($recording['transcript']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="kit-card">
            <div class="kit-card-head"><span>AI 分析结果</span></div>
            <div class="kit-card-body">
                <?php if (!$analysis): ?>
                    <div class="kit-text-muted">
                        <?php if ($recording['status'] === 'completed'): ?>
                            分析已完成，但没有结构化结果。
                        <?php else: ?>
                            暂无分析结果。请先推送转写文本，并配置 LLM 服务后点击「AI 分析」。
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="kit-desc">
                        <div class="kit-row-item kit-full"><span class="kit-k">摘要</span>
                            <span class="kit-v"><?= e($analysis['summary'] ?: '—') ?></span>
                        </div>
                        <div class="kit-row-item"><span class="kit-k">客户意向</span>
                            <?= badge('intents', $analysis['intent_level'] ?? null) ?>
                        </div>
                        <div class="kit-row-item"><span class="kit-k">情绪倾向</span>
                            <span class="kit-v"><?= e($sentimentLabels[$analysis['sentiment'] ?? 'neutral'] ?? '中性') ?></span>
                        </div>
                        <div class="kit-row-item kit-full"><span class="kit-k">下一步</span>
                            <span class="kit-v"><?= e($analysis['next_action'] ?: '—') ?></span>
                        </div>
                        <?php if (!empty($analysis['risk_points'])): ?>
                            <div class="kit-row-item kit-full"><span class="kit-k">风险点</span>
                                <span class="kit-v">
                                    <?php foreach ($analysis['risk_points'] as $risk): ?>
                                        <span class="kit-tag"><?= e($risk) ?></span>
                                    <?php endforeach; ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($analysis['followup']['content'])): ?>
                            <div class="kit-row-item kit-full"><span class="kit-k">跟进记录</span>
                                <span class="kit-v" style="white-space:pre-wrap"><?= e($analysis['followup']['content']) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($analysis['followup']['next_follow_at'])): ?>
                            <div class="kit-row-item"><span class="kit-k">下次跟进</span>
                                <span class="kit-v"><?= e($analysis['followup']['next_follow_at']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
