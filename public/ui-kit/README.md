# UIKit · 轻量通用界面样式库

零依赖、零构建、可整包搬运的后台界面样式体系。把 `ui-kit/` 整个目录复制到任意项目即可使用，
不绑定任何框架、不需要 npm、不需要打包工具。

```
ui-kit/
├── index.html          # 组件预览页（纯静态，双击即可打开）
├── css/uikit.css       # 样式库（约 1.4k 行，含注释）
├── js/uikit.js         # 交互增强层（可选，不引入也能用）
└── README.md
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

浏览器支持：现代浏览器（Chrome / Edge / Firefox / Safari 近两年版本）。
使用了 CSS 自定义属性、Flexbox、Grid、`backdrop-filter`，**不支持 IE**。

---

## 二、命名规范

这是整套类名遵循的规则，看名字就能猜到用途。

| 类别 | 规则 | 示例 |
| --- | --- | --- |
| 布局 / 组件 | 单层短名，全小写，连字符分隔 | `.card` `.btn` `.table` `.row` `.col` |
| 组件子元素 | `组件名-子元素` | `.card-head` `.card-body` `.form-group` `.toast-msg` |
| 修饰符 / 变体 | 独立后缀类，不嵌套 | `.btn-primary` `.btn-sm` `.badge-success` `.stat.primary` |
| 状态 | `is-` 前缀 | `.is-active` `.is-invalid` `.is-busy` `.is-loading` `.is-in` |
| 工具类 | `属性-值[-断点]` | `.mt-3` `.d-flex` `.text-center` `.col-md-6` |
| JS 钩子 | `data-` 属性，不写进 class | `data-ajax` `data-confirm` `data-list-results` |
| 供 JS 查询的类 | 只加 `js-` 前缀或不参与样式 | `.chart-hit`、`[data-field-error]` |

**几条约定**

1. 变体一律用独立类，不用后代选择器堆叠。写 `.btn.btn-primary`，不写 `.btn.primary-btn`。
2. 状态用 `is-` 前缀，且只用于「可被脚本切换」的状态；纯装饰性的差异用变体类。
3. 工具类只做一件事，且带 `!important` —— 保证它能覆盖组件样式（这也是它存在的意义）。
4. 组件内部的元素默认不做外边距，间距由使用者用工具类或父容器控制（避免意外塌陷）。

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
<div class="app">
    <aside class="app-sidebar">
        <div class="brand"><span class="logo">◆</span><span class="brand-text">我的系统</span></div>
        <div class="nav-group">业务中心</div>
        <a class="nav-item is-active" href="/">工作台</a>
        <a class="nav-item" href="/list">数据列表</a>
        <div class="sidebar-foot">v1.0</div>
    </aside>

    <div class="app-main">
        <header class="app-topbar">
            <div class="page-title">数据列表</div>
            <div class="spacer"></div>
            <div class="user-chip">
                <span class="avatar">张</span>
                <span class="user-chip-text">张三</span>
            </div>
        </header>

        <main class="app-content">
            <div class="page-head">
                <h1>数据列表</h1>
                <span class="sub">共 128 条</span>
                <div class="spacer"></div>
                <button class="btn btn-sm btn-primary">+ 新建</button>
            </div>

            <div class="card">
                <div class="card-head">
                    <span>全部数据</span>
                    <div class="spacer"></div>
                    <span class="tag">最近更新 3 分钟前</span>
                </div>
                <div class="card-body tight">
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th class="col-grow">名称</th>
                                <th class="nowrap">状态</th>
                                <th class="nowrap">操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td class="col-grow">
                                    <div class="cell-main">张三</div>
                                    <div class="cell-sub">星辰科技</div>
                                </td>
                                <td class="nowrap"><span class="badge badge-success">已完成</span></td>
                                <td>
                                    <div class="actions">
                                        <button class="btn btn-sm">查看</button>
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
| 容器 | `.container` `.container-fluid` | 定宽居中 / 满宽 |
| 栅格 | `.row` `.col` `.col-1~12` `.col-md-*` `.col-lg-*` | 12 栏，移动优先 |
| 自适应网格 | `.grid-auto` | `auto-fill` 多列，无需媒体查询 |
| 应用骨架 | `.app` `.app-sidebar` `.app-main` `.app-topbar` `.app-content` | 侧栏 + 顶栏 + 内容区 |
| 按钮 | `.btn` + `.btn-primary/success/warning/danger/dark/ghost/outline` | 胶囊形；`.btn-sm/.btn-lg/.btn-block/.btn-square` |
| 按钮组 | `.btn-group` | 多个按钮连成一体 |
| 徽标 | `.badge` + `.badge-primary/success/warning/danger/violet/neutral` | 彩色浅底，用于状态 |
| 标签 | `.tag` | 白底描边，中性信息；内含 `.dot` 显示圆点 |
| 卡片 | `.card` `.card-head` `.card-body(.tight)` `.card-foot` | `.card--overflow` 允许内容向上溢出 |
| 页面标题 | `.page-head` | 标题 + 说明 + 右侧操作 |
| 统计卡 | `.stat` + `.primary/success/warning/danger/violet/neutral` | 顶部彩条 + `.label/.value/.hint` |
| 表单 | `.form-group` `.form-label` `.form-control` `.form-select` | `.form-grid` 两列栅格，`.full` 跨行 |
| 校验态 | `.is-invalid` `.form-hint` `.form-error` | 错误边框 + 说明/错误文字 |
| 勾选 | `.check-line` `.check-grid` | 单行勾选 / 自适应多列勾选 |
| 筛选栏 | `.filter-bar` `.f-item(.grow)` `.f-actions` `.live-hint` | 条件横排自动换行 |
| 表格 | `.table-wrap` > `table.table` | `th/td.nowrap` `.col-grow` `.cell-main` `.cell-sub` `.actions` `.is-active` |
| 提示条 | `.alert` + `.alert-info/success/warning/error` | 浅底 + 同色边框 |
| 键值列表 | `.kv-list` > `.kv` > `.k/.v` | 虚线分隔的两栏 |
| 描述列表 | `.desc` > `.row-item` > `.k/.v` | 详情页信息网格，`.full` 跨行 |
| 进度条 | `.progress` > `i` | `.is-success/is-warning/is-danger`；配 `.progress-row` 用 |
| 时间线 | `.timeline` > `.item` | `success/warning/danger/neutral` 改圆点颜色 |
| 分页 | `.pagination` | `.is-active` `.is-disabled` `.ellipsis` |
| 空状态 | `.empty` > `.big` | 居中图标 + 文案 |
| 图表 | `.bar-chart` `.trend-plot` `.trend-line` `.trend-axis` `.chart-summary` | 纯 CSS/SVG |
| 悬停浮层 | `.chart-hit` > `.chart-tip` | `.tip-head` `.tip-row` `b.is-up/.is-down/.is-flat` |
| 交互组件 | `.toast-host` `.progress-top` `.modal-mask` | 节点由 uikit.js 生成，HTML 里只放 `.toast-host` |

---

## 五、工具类

| 分组 | 写法 | 取值 |
| --- | --- | --- |
| 显示 | `.d-none` `.d-block` `.d-flex` `.d-inline-flex` `.d-grid` | 加断点：`.d-md-none` `.d-lg-flex` |
| Flex 方向 | `.flex-row` `.flex-column` `.flex-wrap` `.flex-nowrap` | |
| Flex 伸缩 | `.flex-1` `.flex-fill` `.flex-none` | |
| 主轴对齐 | `.justify-start` `.justify-center` `.justify-end` `.justify-between` | |
| 交叉轴对齐 | `.align-start` `.align-center` `.align-end` `.align-stretch` | |
| 间隔 | `.gap-0` ~ `.gap-5` | 0/4/8/12/16/24px |
| 外边距 | `.m-*` `.mt-*` `.mr-*` `.mb-*` `.ml-*` `.mx-*` `.my-*` | 刻度 0~6 |
| 内边距 | `.p-*` `.pt-*` `.pr-*` `.pb-*` `.pl-*` `.px-*` `.py-*` | 刻度 0~6 |
| 尺寸 | `.w-100` `.h-100` `.mx-auto` | |
| 文字对齐 | `.text-left` `.text-center` `.text-right` | |
| 文字颜色 | `.text-muted` `.text-soft` `.text-strong` `.text-primary/success/warning/danger/violet` | |
| 背景色 | `.bg-panel` `.bg-sunken` `.bg-primary-soft` `.bg-success-soft` … | |
| 字号 | `.fs-xs` `.fs-sm` `.fs-base` `.fs-md` `.fs-lg` `.fs-xl` `.fs-2xl` | |
| 字重 | `.fw-normal` `.fw-medium` `.fw-bold` | |
| 文本 | `.text-nowrap` `.text-truncate` `.text-break` `.tabular` | |
| 其他 | `.spacer` `.divider` `.visually-hidden` | `.spacer` 是 `flex:1`，用来把后面的内容顶到另一侧 |

**间距刻度**：`0` = 0，`1` = 4px，`2` = 8px，`3` = 12px，`4` = 16px，`5` = 24px，`6` = 32px。
刻度值定义在 `--sp-1` ~ `--sp-6`，需要更多档位时改变量并补对应工具类即可。

---

## 六、响应式

| 断点 | 宽度 | 典型变化 |
| --- | --- | --- |
| `sm` | ≥ 576px | 显示类切换 |
| `md` | ≥ 768px | `col-md-*` 生效；显示类切换 |
| `lg` | ≥ 992px | `col-lg-*` 生效；显示类切换 |
| — | ≤ 992px | `.form-grid` / `.desc` 收成单列 |
| — | ≤ 900px | 侧栏折成顶部横向导航 |
| — | ≤ 576px | `.page-head` 纵向排列；筛选条件占满整行 |

栅格**移动优先**：`.col-6` 在所有尺寸都是 50%；`.col-12 .col-md-6` 表示窄屏整行、≥768px 变半行。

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
| `data-chart` + `.chart-hit` | 图表数据点悬停浮层 |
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

---

## 八、换肤

只覆盖 CSS 变量，不要改 `uikit.css`：

```css
:root {
    --primary: #0f766e;        /* 主色 */
    --primary-hover: #115e59;
    --primary-soft: #ccfbf1;   /* 主色浅底：hover、选中态、浅色徽标 */
    --radius: 10px;            /* 卡片圆角，默认 16px */
    --radius-pill: 6px;        /* 按钮圆角，默认 999px 胶囊形 */
    --sidebar-w: 220px;        /* 侧栏宽度 */
    --container: 1320px;       /* .container 最大宽度 */
}
```

完整变量清单见 `css/uikit.css` 第 1 节「设计令牌」。

---

## 九、裁剪与扩展

- **用不到图表**：删掉 `uikit.css` 里的「8. 组件：图表容器与悬停提示」整节，以及 `uikit.js` 里的 `initCharts` / `positionChartTip`。
- **用不到无刷新交互**：只引 `uikit.css`，不引 `uikit.js` 即可，所有组件照常工作。
- **要加间距档位**：在 `:root` 补 `--sp-7` 等变量，再按同样格式补 `.mt-7` / `.p-7` 等工具类。
- **要加断点**：在文件末尾按现有 `@media (min-width: …)` 的格式复制一份，把 `-md-` 换成新前缀。

---

## 十、已知限制

- **没有暗色模式**。颜色是浅色底硬编码的，做暗色主要是改 `--bg` / `--panel` / `--text` / `--border` 四组变量，但部分组件（如 `.toast`、`.chart-tip`、`.btn`）有字面色值，需要一并处理。
- **按钮默认是胶囊形**（`--radius-pill: 999px`）。要改方角得同时盖 `.btn`、`.badge`、`.tag`。
- **表格必须包 `.table-wrap`**，否则窄屏会撑破布局。
- **`.card` 默认 `overflow: hidden`**（用来裁圆角处的表格行背景）。任何需要向上溢出的浮层，卡片要加 `.card--overflow`。
- **图标不在库里**。示例用的是内联 SVG，需要图标请自备图标集（或直接内联 `<svg><path d="…"/></svg>`）。
- **栅格只到 12 栏**，且只提供了 `md` / `lg` 两档响应式列宽；需要 `sm` / `xl` 按同样格式补。
