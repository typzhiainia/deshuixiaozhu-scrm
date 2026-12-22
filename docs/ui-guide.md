# UIKit 使用指南（`public/ui-kit/`）

本项目的 PC 端前端已全面收敛为独立的 **`public/ui-kit/`** 套件（零构建工具、零 npm 运行时依赖、全量 `kit-` 前缀与 `@layer kit` 级联隔离），可直接整包复制到其它 PHP / 服务端渲染后台项目中复用。

## 1. 目录结构

```text
public/ui-kit/
├── css/
│   ├── tokens.css           # 设计令牌（色彩、字阶、间距、阴影、图表变量）
│   └── uikit.css            # 完整后台骨架、组件样式与响应式工具类（@layer kit）
├── js/
│   ├── uikit.js             # 渐进增强交互层（AJAX 表单、局部刷新、Toast、确认弹窗）
│   └── report-charts.js     # 统计报表 Chart.js 交互图表与一键导出 PNG
├── vendor/
│   └── chart.umd.min.js     # 本地离线版 Chart.js 4.x（按需仅在报表页加载，零 CDN 依赖）
├── index.html               # 纯静态组件预览页
└── README.md                # UIKit 独立说明
```

## 2. 快速接入

```html
<meta name="login-url" content="/login">
<link rel="stylesheet" href="ui-kit/css/tokens.css">
<link rel="stylesheet" href="ui-kit/css/uikit.css">

<!-- 页面底部 -->
<div class="kit-toast-host" aria-live="polite"></div>
<script src="ui-kit/js/uikit.js" defer></script>
```

* `uikit.js` 必须使用 `defer`（在 `DOMContentLoaded` 后初始化）。
* 资源路径建议附带 `filemtime` 版本参数避免缓存污染（`views/layouts/app.php` 已内置）。
* 需要换肤时只需在自定义样式表中覆盖 `:root` 里的 `--kit-*` 变量，不要直接改组件字面量颜色。

## 3. 设计令牌与主题变量（`tokens.css`）

```css
:root {
    --kit-bg: #f5f7fb;
    --kit-panel: #ffffff;
    --kit-primary: #2563eb;
    --kit-primary-hover: #1d4ed8;
    --kit-primary-soft: #eff6ff;
    --kit-chart-created: #93c5fd;
    --kit-chart-deal: #2563eb;
    --kit-chart-ma: #f59e0b;
}
```

## 4. 常用组件类名速查

| 类别 | 类名 | 说明 |
| --- | --- | --- |
| 页面骨架 | `.kit-app` / `.kit-app-sidebar` / `.kit-app-topbar` / `.kit-app-content` | 侧栏 + 顶栏 + 内容区三段式布局 |
| 卡片与统计 | `.kit-card` / `.kit-card-head` / `.kit-card-body` / `.kit-stat` | 卡片容器与 KPI 指标卡 |
| 表单控件 | `.kit-form-group` / `.kit-form-control` / `.kit-form-select` / `.kit-form-error` | 输入框、下拉框、错误态 `.is-invalid` |
| 按钮与徽标 | `.kit-btn` / `.kit-btn-primary` / `.kit-btn-danger` / `.kit-badge` / `.kit-tag` | 按钮与状态徽标 |
| 表格与分页 | `.kit-table-wrap` / `.kit-table` / `.kit-mono` / `.kit-nowrap` | 响应式表格与等宽数字对齐 |
| 工具条与滚动 | `.kit-toolbar-bar` / `.kit-scroll-y` / `.kit-scroll-y--lg` / `.kit-pre-wrap` | 批量操作条与限高滚动容器 |
| 进度条 | `.kit-progress-track` / `.kit-progress-fill` / `.kit-progress-fill--success` | 渠道占比与成交率条 |

## 5. 声明式 JS 交互层（`uikit.js`）

所有交互均通过 `data-*` 属性声明，脚本失效时自动退回传统整页提交：

| 属性 | 作用 |
| --- | --- |
| `<form data-ajax="redirect\|list\|reload\|stay">` | 无刷新提交表单，支持 422 字段级错误定位（`.is-invalid` + `.kit-form-error`）及 401/419 登录态失效跳转 |
| `data-confirm="文案"` | 自定义 `.kit-modal` 确认弹窗，支持 `data-confirm-title`、`data-confirm-ok`、`data-confirm-danger` |
| `<form data-autosubmit>` | 筛选表单自动局部刷新（关键字输入防抖 520ms） |
| `data-list-head` / `data-list-chips` / `data-list-results` | 局部刷新替换区域；替换完成后会派发 `uikit:list-refreshed` 事件 |
| `data-area-province` / `data-area-city` / `data-area-group` | 省市前端联动下拉 |
| `data-check-all="选择器"` | 表格批量全选 / 取消全选 |
| `data-dropdown` | 下拉菜单（无脚本时 CSS `:focus-within` 兜底） |
| `data-flash-alert` | 将服务端闪存提示收敛为右下角 `.kit-toast` 轻提示 |

全局可调用 API：`window.UIKit`（同时兼容别名 `window.CRM`）：
* `UIKit.toast(type, message, timeout)`
* `UIKit.confirm(message, options)`
* `UIKit.refreshList(url, options)`
* `UIKit.progress.start()` / `UIKit.progress.done()`

## 6. 统计报表图表（`report-charts.js`）

报表页按需加载 `ui-kit/vendor/chart.umd.min.js` 与 `ui-kit/js/report-charts.js`：
* 容器使用 `data-report-chart="overview|deal|source"`，内嵌 `<canvas>` 与 `<script type="application/json" data-chart-payload>`；
* 图表配色直接读取 `tokens.css` 中的 `--kit-chart-*` 变量，切换主题时自动生效；
* 卡片头部按钮使用 `data-export-chart="<id>"` 即可导出白底高清 PNG 图片；
* 当筛选条件触发 `uikit:list-refreshed` 局部刷新时，旧图表实例会自动销毁并按新数据重绘；若脚本未加载，`.kit-chart-fallback` 中的纯 CSS/SVG 图表会自动保留作为兜底。
