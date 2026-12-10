# UIKit · 轻量通用界面样式库

零依赖、零构建、可整包搬运的后台界面样式体系。把 `ui-kit/` 整个目录复制到任意项目即可使用，
不绑定任何框架、不需要 npm、不需要打包工具。

**所有类名带 `kit-` 前缀、所有设计令牌带 `--kit-` 前缀，整库位于 `@layer kit` 层**，
所以把它丢进已有项目、或与 Bootstrap 等框架并存时，不会互相串味。见第二节「命名规范」。

```
ui-kit/
├── index.html          # 组件预览页（纯静态，双击即可打开）
├── css/tokens.css      # 设计令牌 —— 整套体系的唯一真相（颜色/字阶/字形/间距/圆角/阴影/图表变量）
├── css/uikit.css       # 组件库，通过 @import 引入 tokens.css

├── js/uikit.js            # 交互增强层（可选，不引入也能用）
├── js/report-charts.js    # 报表 Chart.js 交互图表 + 导出 PNG（可选，需配合 vendor）
├── vendor/chart.umd.min.js # 本地离线版 Chart.js 4.x，零 CDN 依赖（仅报表页按需引入）
└── README.md

> **只要令牌、不要组件？** 单独引入 `css/tokens.css` 即可拿到全部设计变量
> （`--kit-primary` / `--kit-fs-control` / `--kit-sp-3` …），不引入任何类与重置样式。
> 本项目自身的业务样式就是这么用的。
```

> 预览：在浏览器打开 `index.html` 即可看到全部组件的实际效果。
> 如果部署在 Web 服务器上，`/ui-kit/` 与 `/ui-kit/index.html` 都能访问。

---

## 一、接入

```html
<link rel="stylesheet" href="ui-kit/css/uikit.css">
<!-- 需要无刷新交互时才引入下面这行，必须带 defer -->
<script src="ui-kit/js/uikit.js" defer></script>
```

需要交互式图表时再加这两行。**vendor 必须写在 report-charts.js 前面**，两者都带 `defer` 时按书写顺序执行：

```html
<script src="ui-kit/vendor/chart.umd.min.js" defer></script>
<script src="ui-kit/js/report-charts.js" defer></script>
```

浏览器支持：现代浏览器（Chrome / Edge / Firefox / Safari 近两年版本）。
使用了 CSS 自定义属性、Flexbox、Grid、`backdrop-filter`，**不支持 IE**。

---

## 二、命名规范

这是整套类名遵循的规则，看名字就能猜到用途。

| 类别 | 规则 | 示例 |
| --- | --- | --- |
| **命名空间** | **库内类名统一前缀 `kit-`** | `.kit-card` `.kit-btn` `.kit-col-md-6` |
| 布局 / 组件 | 前缀之后用单层短名，全小写，连字符分隔 | `.kit-card` `.kit-btn` `.kit-table` `.kit-row` `.kit-col` |
| 组件子元素 | `组件名-子元素` | `.kit-card-head` `.kit-card-body` `.kit-form-group` `.kit-toast-msg` |
| 修饰符 / 变体 | 独立后缀类，不嵌套 | `.kit-btn-primary` `.kit-btn-sm` `.kit-badge-success` `.kit-stat.kit-primary` |
| 状态 | `is-` 前缀 | `.is-active` `.is-invalid` `.is-busy` `.is-loading` `.is-in` |
| 工具类 | `属性-值[-断点]` | `.kit-mt-3` `.kit-d-flex` `.kit-text-center` `.kit-col-md-6` |
| JS 钩子 | `data-` 属性，不写进 class | `data-ajax` `data-confirm` `data-list-results` |
| 供 JS 查询的类 | 只加 `js-` 前缀或不参与样式 | `.kit-chart-hit`、`[data-field-error]` |

**几条约定**

1. 变体一律用独立类，不用后代选择器堆叠。写 `.kit-btn.kit-btn-primary`，不写 `.kit-btn.primary-btn`。
2. 状态用 `is-` 前缀，且只用于「可被脚本切换」的状态；纯装饰性的差异用变体类。
3. 工具类只做一件事，且带 `!important` —— 保证它能覆盖组件样式（这也是它存在的意义）。
4. 组件内部的元素默认不做外边距，间距由使用者用工具类或父容器控制（避免意外塌陷）。

### 防冲突的三层机制

| 机制 | 做法 | 解决什么问题 |
| --- | --- | --- |
| 类名前缀 | 全部类名带 `kit-` | 不与第三方 CSS 的 `.card` `.btn` `.row` 撞名——这是最常见的冲突来源 |
| 变量前缀 | 全部令牌带 `--kit-` | 宿主页面或别的库定义 `--primary` `--radius` 时互不影响 |
| 层 | 整库包在 `@layer kit { }` 里 | 宿主页面未分层的样式优先级更高，即**宿主总能盖过本库**，本库不会跟宿主抢样式 |

两个故意不加前缀的例外：

- **状态类**：`is-active` / `is-invalid` / `is-open` / `is-loading`。与 Bootstrap 的做法一致，
  它们永远与带前缀的组件类组合出现（`.kit-nav-item.is-active`），选择器优先级已足够自保。
- **`data-*` 属性**：`data-ajax` / `data-confirm` / `data-list-results`。它们属于行为契约而非样式，
  加前缀只会让 HTML 变啰嗦。

> 想让本库盖过宿主样式，反向利用层级即可：在引入本库**之前**先声明 `@layer kit, overrides;`，
> 再把你的覆盖规则写进 `overrides` 层。

### 换肤

只覆盖令牌，不要改 `uikit.css`。因为都在 `kit` 层内，你写在普通样式表里的覆盖会自动生效，无需 `!important`。

---

## 三、最小示例

```html
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="ui-kit/css/uikit.css">
</head>
<body>
<div class="kit-app">
    <aside class="kit-app-sidebar">
        <div class="kit-brand"><span class="kit-logo">◆</span><span class="kit-brand-text">我的系统</span></div>
        <div class="kit-nav-group">业务中心</div>
        <a class="kit-nav-item is-active" href="/">工作台</a>
        <a class="kit-nav-item" href="/list">数据列表</a>
        <div class="kit-sidebar-foot">v1.0</div>
    </aside>

    <div class="kit-app-main">
        <header class="kit-app-topbar">
            <div class="kit-page-title">数据列表</div>
            <div class="kit-spacer"></div>
            <div class="kit-user-chip">
                <span class="kit-avatar">张</span>
                <span class="kit-user-chip-text">张三</span>
            </div>
        </header>

        <main class="kit-app-content">
            <div class="kit-page-head">
                <h1>数据列表</h1>
                <span class="kit-sub">共 128 条</span>
                <div class="kit-spacer"></div>
                <button class="kit-btn kit-btn-sm kit-btn-primary">+ 新建</button>
            </div>

            <div class="kit-card">
                <div class="kit-card-head">
                    <span>全部数据</span>
                    <div class="kit-spacer"></div>
                    <span class="kit-tag">最近更新 3 分钟前</span>
                </div>
                <div class="kit-card-body kit-tight">
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <thead>
                            <tr>
                                <th class="kit-col-grow">名称</th>
                                <th class="kit-nowrap">状态</th>
                                <th class="kit-nowrap">操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td class="kit-col-grow">
                                    <div class="kit-cell-main">张三</div>
                                    <div class="kit-cell-sub">星辰科技</div>
                                </td>
                                <td class="kit-nowrap"><span class="kit-badge kit-badge-success">已完成</span></td>
                                <td>
                                    <div class="kit-actions">
                                        <button class="kit-btn kit-btn-sm">查看</button>
                                    </div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>
</body>
</html>
```

---

## 四、组件速查

| 组件 | 类名 | 说明 |
| --- | --- | --- |
| 容器 | `.kit-container` `.kit-container-fluid` | 定宽居中 / 满宽 |
| 栅格 | `.kit-row` `.kit-col` `.kit-col-1~12` `.col-md-*` `.col-lg-*` | 12 栏，移动优先 |
| 自适应网格 | `.kit-grid-auto` | `auto-fill` 多列，无需媒体查询 |
| 应用骨架 | `.kit-app` `.kit-app-sidebar` `.kit-app-main` `.kit-app-topbar` `.kit-app-content` | 侧栏 + 顶栏 + 内容区 |
| 按钮 | `.kit-btn` + `.kit-btn-primary/success/warning/danger/dark/ghost/outline` | 胶囊形；`.kit-btn-sm/.kit-btn-lg/.kit-btn-block/.kit-btn-square` |
| 按钮组 | `.kit-btn-group` | 多个按钮连成一体 |
| 徽标 | `.kit-badge` + `.kit-badge-primary/success/warning/danger/violet/neutral` | 彩色浅底，用于状态 |
| 标签 | `.kit-tag` | 白底描边，中性信息；内含 `.kit-dot` 显示圆点 |
| 卡片 | `.kit-card` `.kit-card-head` `.kit-card-body(.kit-tight)` `.kit-card-foot` | `.kit-card--overflow` 允许内容向上溢出 |
| 页面标题 | `.kit-page-head` | 标题 + 说明 + 右侧操作 |
| 统计卡 | `.kit-stat` + `.kit-primary/success/warning/danger/violet/neutral` | 顶部彩条 + `.kit-label/.kit-value/.kit-hint` |
| 表单 | `.kit-form-group` `.kit-form-label` `.kit-form-control` `.kit-form-select` | `.kit-form-grid` 两列栅格，`.kit-full` 跨行 |
| 校验态 | `.is-invalid` `.kit-form-hint` `.kit-form-error` | 错误边框 + 说明/错误文字 |
| 勾选 | `.kit-check-line` `.kit-check-grid` | 单行勾选 / 自适应多列勾选 |
| 筛选栏 | `.kit-filter-bar` `.kit-f-item(.kit-grow)` `.kit-f-actions` `.kit-live-hint` | 条件横排自动换行 |
| 表格 | `.kit-table-wrap` > `table.kit-table` | `th/td.kit-nowrap` `.kit-col-grow` `.kit-cell-main` `.kit-cell-sub` `.kit-actions` `.is-active` |
| 提示条 | `.kit-alert` + `.kit-alert-info/success/warning/error` | 浅底 + 同色边框 |
| 键值列表 | `.kit-kv-list` > `.kit-kv` > `.kit-k/.kit-v` | 虚线分隔的两栏 |
| 描述列表 | `.kit-desc` > `.kit-row-item` > `.kit-k/.kit-v` | 详情页信息网格，`.kit-full` 跨行 |
| 进度条 | `.kit-progress` > `i` | `.is-success/is-warning/is-danger`；配 `.kit-progress-row` 用 |
| 时间线 | `.kit-timeline` > `.kit-item` | `success/warning/danger/neutral` 改圆点颜色 |
| 分页 | `.kit-pagination` | `.is-active` `.is-disabled` `.kit-ellipsis` |
| 空状态 | `.kit-empty` > `.kit-big` | 居中图标 + 文案 |
| 图表 | `.kit-bar-chart` `.kit-trend-plot` `.kit-trend-line` `.kit-trend-axis` `.kit-chart-summary` | 纯 CSS/SVG |
| 悬停浮层 | `.kit-chart-hit` > `.kit-chart-tip` | `.kit-tip-head` `.kit-tip-row` `b.is-up/.is-down/.is-flat` |
| 下拉菜单 | `.kit-dropdown` > `.kit-dropdown-toggle` + `.kit-dropdown-menu` | 菜单项 `.kit-dropdown-item`（`.is-danger` 红色），分组 `.kit-dropdown-head` / `.kit-dropdown-divider`，右对齐 `.is-right` |
| 选项卡 | `.kit-tabs` > `.kit-tab` | `.kit-tab.is-active` 显示下划线指示条；内容区用 `.kit-tab-panel` |
| 分段控件 | `.kit-segmented` > 按钮 | 互斥切换，比按钮组更轻；`> .is-active` 表示选中 |
| 开关 | `.kit-switch` > `input[type=checkbox]` | 单元素实现，无需额外标签；`checked` / `disabled` 自动带样式 |
| 分段输入 | `.kit-input-group` | 子元素共享边框；纯文字说明用 `.kit-input-group-text` |
| 面包屑 | `.kit-breadcrumb` > `.kit-breadcrumb-item` | 分隔符由 `::before` 生成，末项加 `.is-active` |
| 头像 | `.kit-avatar` | `.kit-avatar-sm/lg`，浅色 `.kit-avatar-soft`，叠放 `.kit-avatar-group` |
| 状态圆点 | `.kit-dot` | `.kit-dot-primary/success/warning/danger` |
| 加载态 | `.kit-spinner` | `.kit-spinner-sm/lg`；整块占位用 `.kit-loading-block` |
| 骨架屏 | `.kit-skeleton` | `.kit-skeleton-title/text/short/block/circle`，用高度宽度类拼形状 |
| 表头吸顶 | `.kit-sticky-head` | 加在 `table` 上；外层 `.kit-table-wrap` 需设 `max-height` 与 `overflow:auto` |
| 交互组件 | `.kit-toast-host` `.kit-progress-top` `.kit-modal-mask` | 节点由 uikit.js 生成，HTML 里只放 `.kit-toast-host` |

---

## 五、工具类

| 分组 | 写法 | 取值 |
| --- | --- | --- |
| 显示 | `.kit-d-none` `.kit-d-block` `.kit-d-flex` `.kit-d-inline-flex` `.kit-d-grid` | 加断点：`.kit-d-md-none` `.kit-d-lg-flex` |
| Flex 方向 | `.kit-flex-row` `.kit-flex-column` `.kit-flex-wrap` `.kit-flex-nowrap` | |
| Flex 伸缩 | `.kit-flex-1` `.kit-flex-fill` `.kit-flex-none` | |
| 主轴对齐 | `.kit-justify-start` `.kit-justify-center` `.kit-justify-end` `.kit-justify-between` | |
| 交叉轴对齐 | `.kit-align-start` `.kit-align-center` `.kit-align-end` `.kit-align-stretch` | |
| 间隔 | `.kit-gap-0` ~ `.kit-gap-5` | 0/4/8/12/16/24px |
| 外边距 | `.m-*` `.mt-*` `.mr-*` `.mb-*` `.ml-*` `.mx-*` `.my-*` | 刻度 0~6 |
| 内边距 | `.p-*` `.pt-*` `.pr-*` `.pb-*` `.pl-*` `.px-*` `.py-*` | 刻度 0~6 |
| 尺寸 | `.kit-w-100` `.kit-h-100` `.kit-mx-auto` | |
| 文字对齐 | `.kit-text-left` `.kit-text-center` `.kit-text-right` | |
| 文字颜色 | `.kit-text-muted` `.kit-text-soft` `.kit-text-strong` `.kit-text-primary/success/warning/danger/violet` | |
| 背景色 | `.kit-bg-panel` `.kit-bg-sunken` `.kit-bg-primary-soft` `.kit-bg-success-soft` … | |
| 字号 | `.kit-fs-overline` `.kit-fs-micro` `.kit-fs-caption` `.kit-fs-label` `.kit-fs-sub` `.kit-fs-control` `.kit-fs-body` `.kit-fs-title-sm` `.kit-fs-title` `.kit-fs-heading` `.kit-fs-display-sm` `.kit-fs-display` | 12 档，名称与令牌一一对应，含义见「字阶与设计初衷」 |
| 字重 | `.kit-fw-normal` `.kit-fw-medium` `.kit-fw-bold` | |
| 文本 | `.kit-text-nowrap` `.kit-text-truncate` `.kit-text-break` `.kit-tabular` | |
| 定位 | `.kit-relative` `.kit-absolute` `.kit-sticky` `.kit-fixed` | |
| 层级 | `.kit-z-0` `.kit-z-1` `.kit-z-10` `.kit-z-20` `.kit-z-50` | |
| 溢出 | `.kit-overflow-hidden` `.kit-overflow-auto` `.kit-overflow-x-auto` | |
| 圆角 | `.kit-rounded-0` `.kit-rounded` `.kit-rounded-md` `.kit-rounded-lg` `.kit-rounded-pill` `.kit-rounded-circle` | |
| 边框 | `.kit-border` `.kit-border-top` `.kit-border-bottom` `.kit-border-left` `.kit-border-0` | |
| 透明度 | `.kit-opacity-0` `.kit-opacity-25` `.kit-opacity-50` `.kit-opacity-75` | |
| 可见性与交互 | `.kit-invisible` `.kit-pointer-events-none` `.kit-user-select-none` `.kit-cursor-pointer` `.kit-cursor-not-allowed` | |
| 媒体 | `.kit-object-fit-cover` `.kit-object-fit-contain` | |
| 多行截断 | `.kit-line-clamp-1` `.kit-line-clamp-2` `.kit-line-clamp-3` | 单行截断仍用 `.kit-text-truncate` |
| 其他 | `.kit-spacer` `.kit-divider` `.kit-visually-hidden` | `.kit-spacer` 是 `flex:1`，用来把后面的内容顶到另一侧 |

### 响应式变体

上表所有「间距 / Flex 方向 / 对齐 / 宽度 / 文字对齐」分组都提供 `-md-`（≥768px）与 `-lg-`（≥992px）两档响应式写法，
例如 `.kit-mt-md-0`、`.kit-flex-md-row`、`.kit-w-md-100`、`.kit-text-md-center`。

**间距刻度**：`0` = 0，`1` = 4px，`2` = 8px，`3` = 12px，`4` = 16px，`5` = 24px，`6` = 32px。
刻度值定义在 `--kit-sp-1` ~ `--kit-sp-6`，需要更多档位时改变量并补对应工具类即可。

---

## 六、响应式

| 断点 | 宽度 | 典型变化 |
| --- | --- | --- |
| `sm` | ≥ 576px | 显示类切换 |
| `md` | ≥ 768px | `col-md-*` 生效；显示类切换 |
| `lg` | ≥ 992px | `col-lg-*` 生效；显示类切换 |
| — | ≤ 992px | `.kit-form-grid` / `.kit-desc` 收成单列 |
| — | ≤ 900px | 侧栏折成顶部横向导航 |
| — | ≤ 576px | `.kit-page-head` 纵向排列；筛选条件占满整行 |

栅格**移动优先**：`.kit-col-6` 在所有尺寸都是 50%；`.kit-col-12 .kit-col-md-6` 表示窄屏整行、≥768px 变半行。

### 响应式工具类

基础工具类在所有尺寸生效；带 `-md-` / `-lg-` 的是**该断点及以上**才覆盖，写法与栅格一致。

| 分组 | 写法 | 说明 |
| --- | --- | --- |
| 间距 | `.kit-m-md-3` `.kit-mt-md-0` `.kit-mb-md-4` `.kit-p-md-2` `.kit-px-lg-4` | 刻度 0~6，`md` / `lg` 两档 |
| Flex 方向 | `.kit-flex-md-row` `.kit-flex-md-column` `.kit-flex-md-wrap` | 窄屏竖排、宽屏横排的常规做法 |
| 对齐 | `.kit-justify-md-between` `.kit-justify-md-center` `.kit-align-md-center` | |
| 宽度 | `.kit-w-md-auto` `.kit-w-md-100` | 手机上占满整行、桌面按内容宽度 |
| 文字对齐 | `.kit-text-md-left` `.kit-text-md-center` `.kit-text-md-right` | |

```html
<!-- 手机上竖排 + 不留白，≥768px 起横排 + 归零外边距 -->
<div class="kit-d-flex kit-flex-column kit-flex-md-row kit-mb-3 kit-mb-md-0">
    <a class="kit-btn kit-btn-primary kit-w-md-auto">保存</a>
</div>
```

> 想表达「只在手机上生效」，用移动优先写法：手机的值写成基础类，在 `-md-` 上覆盖。
> 这样不需要引入 `max-width` 变体，命名规则也保持一致（`-md-` 永远表示「及以上」）。

### 移动端专门处理

这些都是移动端独有的坑，做了针对性处理，桌面端行为不变：

| 问题 | 处理 |
| --- | --- |
| 点击目标太小 | `(pointer: coarse)` 下按钮最小高 38px（`-sm` 32px）、菜单项 42px、分页 36px、导航项 40px |
| 点击有 300ms 延迟 | 可点元素加 `touch-action: manipulation`，去掉双击缩放的等待 |
| 悬停状态「黏住」 | 卡片阴影、统计卡阴影、表格行高亮的 `:hover` 收进 `(hover: hover) and (pointer: fine)`，触摸设备不再残留高亮 |
| 图表浮层点不出来 | 触摸设备没有 hover，改为 `(hover: none)` 下按 `:focus` 显示，**点一下柱子即出、点别处收起** |
| iOS 聚焦输入框自动放大 | ≤768px 时输入框字号抬到 16px（低于 16px 会触发 Safari 缩放且不缩回） |
| 手机浏览器地址栏顶掉高度 | `.kit-app` / `.kit-app-sidebar` 用 `100dvh`（回退 `100vh`） |
| 刘海与手势条遮挡 | ≤900px 时给顶栏、内容区、Toast 容器加 `env(safe-area-inset-*)`，未适配设备取 0 无副作用 |
| 弹窗按钮拇指够不到 | ≤768px 弹窗底部按钮改为整行、确认键在上 |
| 卡片头被长标题撑破 | `.kit-card-head` / `.kit-card-foot` 允许换行 |
---

## 七、交互层（uikit.js）

全部用 `data-*` 属性声明，**脚本没加载时页面自动退回传统整页提交，功能不受影响**。

| 写法 | 效果 |
| --- | --- |
| `<form data-ajax>` 或 `data-ajax="redirect"` | 无刷新提交，成功后跳转到服务端返回地址 |
| `data-ajax="list"` | 成功后只刷新 `data-list-*` 区域，保留滚动位置与筛选状态 |
| `data-ajax="reload"` | 成功后整页刷新 |
| `data-ajax="stay"` | 只弹提示，不跳转不刷新 |
| `data-confirm="文案"` | 用自定义弹窗替代原生 `confirm` |
| `data-confirm-title/-ok/-danger` | 弹窗标题 / 确认按钮文字 / 危险样式（可写在提交按钮上覆盖表单设置） |
| `data-autosubmit` | 筛选表单：条件改动即查询（关键字输入防抖 520ms） |
| `data-list-head` / `-chips` / `-results` | 声明可被局部替换的区域 |
| `data-area-province` / `data-area-city` / `data-area-group` | 省市级联下拉 |
| `data-dropdown` | 下拉菜单容器，点开关切 `.is-open`，点空白处 / Esc 关闭；项上加 `data-keep-open` 可不自动收起 |
| `data-chart` + `.kit-chart-hit` | 图表数据点悬停浮层 |
| `data-flash-alert` | 服务端渲染的提示，自动收敛成 Toast 并移除原节点 |
| `<a data-no-ajax>` | 该链接不走局部刷新 |
| `<meta name="login-url" content="/login">` | 登录失效 / 退出登录的跳转目标 |

### 后端契约

服务端通过请求头判断是否 AJAX：`X-Requested-With: XMLHttpRequest` 或 `Accept` 含 `application/json`。

```jsonc
// 成功，跳转
{ "ok": true, "redirect": "/list" }

// 成功，提示 + 跳转（提示会在跳转后弹出）
{ "ok": true, "message": "已删除", "redirect": "/list" }

// 成功，只提示
{ "ok": true, "message": "已保存" }

// 校验失败：HTTP 422，errors 是「字段名 => 提示」，字段名要能对上控件的 name
{
  "ok": false,
  "message": "姓名不能为空；手机号格式不正确",
  "errors": { "name": "姓名不能为空", "phone": "手机号格式不正确" }
}
```

- **HTTP 401 / 419** 会被当成「登录失效」，前端跳 `login-url`。不要用这两个状态码表达业务错误。
- 返回**非 JSON**（调试页、500 错误页）时，前端自动退回传统整页提交，不会白屏。
- `errors` 返回**数组**而不是对象时，前端无法定位字段，只会弹一句合并提示。

### 可调用的 API

```js
UIKit.toast('success', '已保存');            // type: success | error | warning | info
UIKit.toast('error', '出错了', 8000);         // 第三参数：停留毫秒

const ok = await UIKit.confirm('确定删除？', {
    title: '删除记录', okText: '删除', danger: true
});

await UIKit.refreshList(location.href);       // 手动局部刷新
UIKit.progress.start();                       // 顶部进度条
UIKit.progress.done();
```

### 报表图表（report-charts.js）

`uikit.js` 只提供纯 CSS/SVG 图表的悬停浮层。要交互式图表（悬停读数、局部刷新重绘、导出 PNG）时引入
`vendor/chart.umd.min.js` + `js/report-charts.js`，零 CDN 依赖。

```html
<div class="kit-card">
    <div class="kit-card-head">
        <span>新增 / 成交趋势</span>
        <div class="kit-spacer"></div>
        <!-- 导出按钮默认隐藏，图表渲染成功后由 .is-chartjs-ready 打开 -->
        <button type="button" class="kit-btn kit-btn-sm kit-chart-export" data-export-chart="overview">导出图片</button>
    </div>
    <div class="kit-card-body">
        <!-- 画布容器默认 display:none，同样由 .is-chartjs-ready 打开 -->
        <div class="kit-chart-canvas-wrap" data-report-chart="overview" data-export-name="趋势图">
            <canvas aria-label="新增与成交趋势图"></canvas>
            <script type="application/json" data-chart-payload>[
                {"date":"03-01","created":12,"deal":2}
            ]</script>
        </div>
        <!-- 兜底图：Chart.js 不可用时保留，渲染成功后自动隐藏 -->
        <div class="kit-chart-fallback">…纯 CSS/SVG 图表…</div>
    </div>
</div>
```

| 写法 | 效果 |
| --- | --- |
| `data-report-chart="overview\|deal\|source"` | 图表类型：新增/成交柱状图、成交+7 日均线、渠道来源环形图 |
| `<script type="application/json" data-chart-payload>` | 画布容器内的 JSON 数据，字段随类型而定 |
| `data-export-name` | 导出 PNG 的文件名（不含扩展名） |
| `data-export-chart` | 导出按钮，值要与同卡片的 `data-report-chart` 一致 |

- **渐进增强**：Chart.js 或脚本加载失败时，画布容器与导出按钮保持隐藏，只显示 `.kit-chart-fallback` 里的纯 CSS/SVG 图。
- **局部刷新**：监听 `uikit:list-refreshed`，`data-ajax="list"` 换掉区域后自动重绘。
- **图表配色**取自 `--kit-chart-*` 令牌，换肤时一并覆盖即可。

---

## 八、换肤

只覆盖 CSS 变量，不要改 `uikit.css`：

```css
:root {
    --kit-primary: #0f766e;        /* 主色 */
    --kit-primary-hover: #115e59;
    --kit-primary-soft: #ccfbf1;   /* 主色浅底：hover、选中态、浅色徽标 */
    --kit-radius: 10px;            /* 卡片圆角，默认 14px */
    --kit-radius-pill: 6px;        /* 按钮圆角，默认 999px 胶囊形 */
    --kit-sidebar-w: 220px;        /* 侧栏宽度 */
    --kit-container: 1320px;       /* .kit-container 最大宽度 */
}
```

换主色时**要连派生色一起覆盖**，否则聚焦光圈、描边、浅底文字会留在旧色系：

```css
:root {
    --kit-primary: #0f766e;
    --kit-primary-hover: #115e59;
    --kit-primary-soft: #ccfbf1;
    --kit-primary-tint: #f0fdfa;                    /* 按钮悬停极浅底 */
    --kit-primary-border: #99f6e4;                  /* 主色描边 */
    --kit-primary-deep: #115e59;                    /* 浅底上的主色文字 */
    --kit-primary-ring: rgba(15, 118, 110, .14);    /* 聚焦光圈 */
    --kit-primary-wash: rgba(15, 118, 110, .07);    /* 大面积悬停底色 */
    --kit-primary-glow: rgba(15, 118, 110, .6);     /* 进度条光晕 */
}
```

`--kit-success-*` / `--kit-warning-*` / `--kit-danger-*` / `--kit-violet-*` / `--kit-info-*` 同理，
每组都有 `-soft`（浅底）、`-deep`（浅底上的文字）、`-border`（描边）三个派生色；
另有中性的 `--kit-hover`（悬停底色）与深色浮层的 `--kit-tooltip-bg` / `--kit-tooltip-mute` / `--kit-overlay`。

完整变量清单见 `css/tokens.css`。

---

## 九、裁剪与扩展

- **用不到图表**：删掉 `uikit.css` 里的「9. 组件：图表容器与悬停提示」整节，以及 `uikit.js` 里的 `initCharts` / `positionChartTip`。
- **用不到无刷新交互**：只引 `uikit.css`，不引 `uikit.js` 即可，所有组件照常工作。
- **要加间距档位**：在 `:root` 补 `--sp-7` 等变量，再按同样格式补 `.mt-7` / `.p-7` 等工具类。
- **要加断点**：在文件末尾按现有 `@media (min-width: …)` 的格式复制一份，把 `-md-` 换成新前缀。

---

## 十、单位规范

**基准：`1rem = 16px`（浏览器默认字号）。** 令牌里的每个 `rem` 都标了等效 px，读源码时不必心算。

| 单位 | 用途 | 为什么是这个 |
| --- | --- | --- |
| `rem` | 字号、间距、尺寸、圆角、容器宽度 | **跟随用户浏览器默认字号等比缩放**。用户把默认字号从 16px 调到 20px，整套 UI 一起放大 25%，而不是只有文字变大、控件挤在一起 |
| `em` | 媒体查询断点 | 同理：用户调大默认字号时会提前落到窄屏布局，而不是等视口真的变窄 |
| `px` | 边框、描边、阴影、字距 | 1px 发丝线不该随字号变成 1.5px；这些是视觉细节不是布局 |
| `%` | 栅格、进度条、圆点 | 与容器相关，不该有绝对尺寸 |
| `dvh` | 视口高度 | 回退 `vh`，避免移动端地址栏把内容顶出视口 |

**一个容易踩的例外**：为压住相邻 1px 边框而写的负外边距（`.kit-btn-group`、`.kit-input-group` 的 `margin-left: -1px`）和 `.kit-tab` 活动指示条的 `bottom: -1px`，**必须保持 px**——它们补偿的是 1px 边框，改成 rem 在非默认字号下会错位。

### 这样规范之后能做什么

```css
/* 整体缩放界面：改根字号即可，所有 rem 尺寸跟着走 */
html { font-size: 18px; }        /* 16px → 18px，界面整体放大 12.5% */

/* 或者什么都不用改 */
/* 用户在浏览器设置里把默认字号调到 20px，本库所有 rem 自动放大 25%，
   而 1px 边框、阴影、圆点仍然保持精确——这正是单位分层的意图 */
```

上表里 `rem` 与 `px` 的分工不是随意的：**能被用户字号偏好驱动的用 rem，纯视觉细节用 px**。

改造时做过全量等价性校验：**347 处 px 转 rem 后，`rem × 16` 与原值逐一相等**，
所以在浏览器默认字号下渲染与改造前完全一致，不会出现像素漂移。

## 十一、字阶与设计初衷

这一节记录本库**为什么这样设计**。改样式之前先读它——否则很容易把刻意的设计当成「不一致」而改坏。

### 六条初衷

| # | 初衷 | 具体体现 |
| --- | --- | --- |
| 1 | **Google Material 取向的浅色后台** | 色值即 Material 标准色（`#1a73e8` / `#188038` / `#d93025` / `#673ab7`）；阴影分三段 elevation；按钮、徽标、标签一律胶囊形 |
| 2 | **面向中文的信息密度** | 字阶以 **0.5px 为步进**，不按 1~2px 跳档——中文字形方整、笔画密，半像素差异比拉丁字母更可感。控件主体 13.5px 刻意比正文 14px 小半档，让界面像「工具」而不是「文档」 |
| 3 | **视觉优先于网格** | 内边距按控件逐个调优（输入框 9/13、表头 11/16、单元格 13/16），不强行对齐 4px 网格 |
| 4 | **圆角分层** | 大容器 20 > 容器 16 > 小容器 10 > 控件 8，标签与操作全胶囊；外层圆角大于内层，符合嵌套圆角的视觉规律 |
| 5 | **尺寸分两类** | 文字层级（`--kit-fs-*`）与字形尺寸（`--kit-glyph-*`）分开，图标大小不用 `font-size` 表达 |
| 6 | **用色收敛** | 语义色与 `-soft` 浅底一一配对，任何色块都能找到配套浅底 |

### 字阶：12 档，全部按语义角色命名

| 令牌 | 16px 基准 | 语义角色 |
| --- | --- | --- |
| `--kit-fs-overline` | 11px | 大写小标签、图表刻度 |
| `--kit-fs-micro` | 11.5px | 计数徽标、脚注 |
| `--kit-fs-caption` | 12px | 徽标、辅助说明、单元格副标题、浮层 |
| `--kit-fs-label` | 12.5px | 表头、字段标签、小按钮 |
| `--kit-fs-sub` | 13px | 次级辅助文字（页面副标题、分页、顶栏用户名） |
| `--kit-fs-control` | 13.5px | **控件与表格主体**（按钮 / 输入框 / 表格 / 导航） |
| `--kit-fs-body` | 14px | 正文基准 |
| `--kit-fs-title-sm` | 14.5px | 卡片标题 |
| `--kit-fs-title` | 16px | 区块 / 卡片 / 弹窗标题 |
| `--kit-fs-heading` | 17px | 页面标题、图表数值 |
| `--kit-fs-display-sm` | 20px | 二级标题 |
| `--kit-fs-display` | 26px | 一级标题、统计大数字 |

**为什么不合并成 5~6 档？** 因为相邻两档之间往往就是「语义不同」：
`caption`（12，徽标）与 `label`（12.5，表头）只差 0.5px，但一个用于信息标记、一个用于字段说明，
视觉上要能区分开。合并它们会丢掉设计意图。工具类也是 12 档，命名与令牌一一对应
（`.kit-fs-caption` ↔ `--kit-fs-caption`）。

### 字形尺寸为什么独立

图标与文字层级是两件事。用 `font-size` 调图标大小会让「字阶」失真——读代码的人
无法判断 `font-size: 34px` 到底是「一个超大的标题」还是「一个空状态图标」。

| 令牌 | 16px 基准 | 用途 |
| --- | --- | --- |
| `--kit-glyph-sm` | 15px | 行内图标（与控件文字同行时视觉齐平） |
| `--kit-glyph` | 18px | 可点图标（关闭按钮等，按手指点得准定尺寸）|
| `--kit-glyph-xl` | 34px | 空状态等大图示 |

### 间距为什么不对齐 4px 网格

间距刻度 `--kit-sp-1` ~ `--kit-sp-6` 是 4px 网格，但**组件内部的内边距刻意按控件逐个调优**：
输入框 `9px 13px`、表头 `11px 16px`、单元格 `13px 16px`。这些差值让边框、行高与文字基线看起来「正」，
强行归到网格反而让控件显得松垮。要保留这个意图，正确做法是把它们归成
「控件内边距」「单元格内边距」这类**语义**，而不是把数值归并到网格上。

## 十二、已知限制

- **没有暗色模式**。颜色是浅色底硬编码的，做暗色主要是改 `--kit-bg` / `--kit-panel` / `--kit-text` / `--kit-border` 四组变量，但部分组件（如 `.kit-toast`、`.kit-chart-tip`、`.kit-btn`）有字面色值，需要一并处理。
- **按钮默认是胶囊形**（`--kit-radius-pill: 999px`）。要改方角得同时盖 `.kit-btn`、`.kit-badge`、`.kit-tag`。
- **表格必须包 `.kit-table-wrap`**，否则窄屏会撑破布局。
- **`.kit-card` 默认 `overflow: hidden`**（用来裁圆角处的表格行背景）。任何需要向上溢出的浮层，卡片要加 `.kit-card--overflow`。
- **图标不在库里**。示例用的是内联 SVG，需要图标请自备图标集（或直接内联 `<svg><path d="…"/></svg>`）。
- **栅格只到 12 栏**，且只提供了 `md` / `lg` 两档响应式列宽；需要 `sm` / `xl` 按同样格式补。
- **移动端只做到「适配」，没做「移动优先设计」**：侧栏在 ≤900px 折成顶部横向导航，而不是抽屉式汉堡菜单；
  表格是横向滚动，没有转成卡片式堆叠。要这两种交互得自己加结构和脚本。
- **没测过真机**。上述移动端处理都是按标准缺陷逐条修的（视口高度、黏滞悬停、iOS 缩放、安全区、触摸目标），
  但实际手感（尤其是图表浮层跟手程度、横向导航的滚动体验）建议在手机上过一遍。
