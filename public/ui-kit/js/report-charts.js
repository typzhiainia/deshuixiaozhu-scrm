/* ============================================================
 * UIKit · 统计报表 Chart.js 交互增强（本地离线版，零 CDN 依赖）
 * ------------------------------------------------------------
 * 渐进增强：Chart.js 加载成功时渲染交互式 Canvas 图表，并在容器上标记
 * .is-chartjs-ready 隐藏纯 CSS/SVG 兜底；若脚本不可用则自动保留原图。
 * 支持 uikit:list-refreshed 局部刷新重绘与一键导出 PNG 图片。
 * ============================================================ */
(function () {
    'use strict';

    var instances = [];

    function cssVar(name, fallback) {
        var val = getComputedStyle(document.documentElement).getPropertyValue(name);
        return (val && val.trim()) || fallback;
    }

    function destroyAll() {
        while (instances.length) {
            var item = instances.pop();
            try { item.chart.destroy(); } catch (e) { /* ignore */ }
        }
    }

    function exportChartPng(chart, filename) {
        if (!chart || !chart.canvas) { return; }
        var src = chart.canvas;
        var out = document.createElement('canvas');
        out.width = src.width;
        out.height = src.height;
        var ctx = out.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(src, 0, 0);

        var link = document.createElement('a');
        link.download = (filename || 'chart') + '.png';
        link.href = out.toDataURL('image/png', 1.0);
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    function baseOptions(palette) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            animation: { duration: 360 },
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    align: 'end',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 8,
                        boxHeight: 8,
                        padding: 14,
                        color: palette.textSoft,
                        font: { family: palette.font, size: 12 }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(15, 23, 42, 0.94)',
                    titleColor: '#f8fafc',
                    bodyColor: '#e2e8f0',
                    borderColor: 'rgba(148, 163, 184, 0.25)',
                    borderWidth: 1,
                    padding: 11,
                    cornerRadius: 8,
                    displayColors: true,
                    titleFont: { family: palette.font, size: 12.5, weight: '600' },
                    bodyFont: { family: palette.font, size: 12 }
                }
            }
        };
    }

    function renderOverview(canvas, rows, palette) {
        var labels = rows.map(function (r) { return r.date; });
        var created = rows.map(function (r) { return Number(r.created) || 0; });
        var deals = rows.map(function (r) { return Number(r.deal) || 0; });
        var opts = baseOptions(palette);
        opts.scales = {
            x: {
                grid: { display: false },
                ticks: { color: palette.axis, maxTicksLimit: 10, font: { family: palette.font, size: 11 } }
            },
            y: {
                beginAtZero: true,
                grid: { color: palette.grid },
                border: { display: false },
                ticks: { precision: 0, color: palette.axis, font: { family: palette.font, size: 11 } }
            }
        };

        return new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: '新增客资',
                        data: created,
                        backgroundColor: palette.created,
                        borderRadius: 4,
                        maxBarThickness: 22
                    },
                    {
                        label: '成交数量',
                        data: deals,
                        backgroundColor: palette.deal,
                        borderRadius: 4,
                        maxBarThickness: 22
                    }
                ]
            },
            options: opts
        });
    }

    function renderDeal(canvas, rows, palette) {
        var labels = rows.map(function (r) { return r.date; });
        var deals = rows.map(function (r) { return Number(r.deal) || 0; });
        var avg7 = rows.map(function (r) { return Number(r.avg7) || 0; });
        var opts = baseOptions(palette);
        opts.scales = {
            x: {
                grid: { display: false },
                ticks: { color: palette.axis, maxTicksLimit: 10, font: { family: palette.font, size: 11 } }
            },
            y: {
                beginAtZero: true,
                grid: { color: palette.grid },
                border: { display: false },
                ticks: { precision: 0, color: palette.axis, font: { family: palette.font, size: 11 } }
            }
        };
        opts.plugins.tooltip.callbacks = {
            title: function (items) {
                if (!items.length) { return ''; }
                var row = rows[items[0].dataIndex];
                return row ? (row.date + (row.weekday ? '  ' + row.weekday : '')) : '';
            },
            afterBody: function (items) {
                if (!items.length) { return []; }
                var row = rows[items[0].dataIndex];
                if (!row) { return []; }
                var deltaText = row.delta === null || row.delta === undefined
                    ? '—'
                    : (row.delta > 0 ? '+' + row.delta + ' ↑' : (row.delta < 0 ? String(row.delta) + ' ↓' : '持平'));
                return [
                    '当日新增：' + row.created + ' 条',
                    '成交占比：' + (row.ratio === null || row.ratio === undefined ? '—' : row.ratio + '%'),
                    '较前一日：' + deltaText,
                    '累计成交：' + row.cumulative + ' 单'
                ];
            }
        };

        return new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: '当日成交',
                        data: deals,
                        backgroundColor: palette.deal,
                        borderRadius: 4,
                        maxBarThickness: 24,
                        order: 2
                    },
                    {
                        type: 'line',
                        label: '7 日移动平均',
                        data: avg7,
                        borderColor: palette.ma,
                        backgroundColor: palette.ma,
                        borderWidth: 2,
                        borderDash: [5, 4],
                        tension: 0.32,
                        pointRadius: 2,
                        pointHoverRadius: 5,
                        fill: false,
                        order: 1
                    }
                ]
            },
            options: opts
        });
    }

    function renderSource(canvas, rows, palette) {
        var topRows = rows.slice(0, 8);
        var labels = topRows.map(function (r) { return r.label; });
        var values = topRows.map(function (r) { return Number(r.total) || 0; });
        var total = values.reduce(function (a, b) { return a + b; }, 0);
        var colors = [
            palette.deal, '#3b82f6', '#0ea5e9', '#14b8a6',
            '#10b981', '#f59e0b', '#8b5cf6', '#64748b'
        ];
        var opts = baseOptions(palette);
        opts.plugins.legend.position = 'right';
        opts.plugins.legend.align = 'center';
        opts.plugins.tooltip.callbacks = {
            label: function (ctx) {
                var val = Number(ctx.raw) || 0;
                var pct = total > 0 ? (val / total * 100).toFixed(1) : '0.0';
                return ' ' + ctx.label + '：' + val + ' 条 (' + pct + '%)';
            }
        };

        return new window.Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors.slice(0, labels.length),
                    borderColor: '#ffffff',
                    borderWidth: 2,
                    hoverOffset: 5
                }]
            },
            options: Object.assign(opts, { cutout: '62%' })
        });
    }

    function mountAll() {
        if (typeof window.Chart !== 'function') { return; }
        destroyAll();

        var palette = {
            created: cssVar('--kit-chart-created', '#93c5fd'),
            deal: cssVar('--kit-chart-deal', '#2563eb'),
            ma: cssVar('--kit-chart-ma', '#f59e0b'),
            grid: cssVar('--kit-chart-grid', 'rgba(148, 163, 184, 0.24)'),
            axis: cssVar('--kit-chart-axis', '#94a3b8'),
            textSoft: cssVar('--kit-text-soft', '#475569'),
            font: cssVar('--kit-font', 'sans-serif')
        };

        Array.prototype.forEach.call(document.querySelectorAll('[data-report-chart]'), function (host) {
            var kind = host.getAttribute('data-report-chart');
            var canvas = host.querySelector('canvas');
            var script = host.querySelector('script[data-chart-payload]');
            if (!canvas || !script) { return; }

            var payload;
            try { payload = JSON.parse(script.textContent || '[]'); } catch (e) { return; }
            if (!Array.isArray(payload) || !payload.length) { return; }

            // 画布容器默认 display:none（避免脚本不可用时留出空白），而 Chart.js 构造时要测量
            // 容器尺寸，所以先打开再渲染；渲染失败则撤掉标记，退回纯 CSS/SVG 兜底图。
            // 标记打在卡片上，画布容器与导出按钮都在卡片内；没有卡片时退而打在容器自身。
            var scope = (host.closest && host.closest('.kit-card')) || host;
            scope.classList.add('is-chartjs-ready');

            var chart = null;
            try {
                if (kind === 'overview') {
                    chart = renderOverview(canvas, payload, palette);
                } else if (kind === 'deal') {
                    chart = renderDeal(canvas, payload, palette);
                } else if (kind === 'source') {
                    chart = renderSource(canvas, payload, palette);
                }
            } catch (e) {
                chart = null;
            }

            if (chart) {
                instances.push({ id: kind, chart: chart, scope: scope, filename: host.getAttribute('data-export-name') || kind });
                return;
            }

            // 渲染失败：撤掉就绪标记。同一作用域里若还有其它渲染成功的图表则保留。
            var stillReady = instances.some(function (item) { return item.scope === scope; });
            if (!stillReady) { scope.classList.remove('is-chartjs-ready'); }
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-export-chart]') : null;
        if (!btn) { return; }
        var id = btn.getAttribute('data-export-chart');
        for (var i = 0; i < instances.length; i++) {
            if (instances[i].id === id) {
                exportChartPng(instances[i].chart, instances[i].filename);
                return;
            }
        }
    });

    document.addEventListener('uikit:list-refreshed', mountAll);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountAll);
    } else {
        mountAll();
    }
})();
