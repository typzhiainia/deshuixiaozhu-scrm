# UI 套件使用指南（app.css + app.js）

`public/assets/css/app.css`（约 930 行）和 `public/assets/js/app.js`（约 730 行）可以抽出来在别的项目里用，
但**它不是 Bootstrap 那种框架**，先看清它的定位，能省掉后面很多返工。

---

## 一、能复用到什么程度

| 类别 | 内容 | 能否直接用 |
| --- | --- | --- |
| **可直接复用** | 按钮、徽标、卡片、表格、表单、提示条、分页、统计卡、空状态、时间线、漏斗、柱状图、Toast、确认弹窗、工具类 | 能。复制两个文件即可，改 `:root` 变量换肤 |
| **需要改配置** | 页面骨架（侧边栏 244px、内容区 padding）、导航项、响应式断点（1180 / 900） | 能用，尺寸和断点按需改 |
| **需要自己接后端** | 无刷新提交、局部刷新、字段级校验错误、登录失效跳转 | 前端已写好，但必须按第五节返回约定的 JSON |
| **业务语义组件** | `.funnel`（销售漏斗）、`.timeline`（跟进时间线）、`.stat` 的六种色系 | 样式能用，但换个场景通常要重做 |
| **改名可复用** | `.area-tag`（蓝色小药丸标签）、`.live-hint`（带绿点的小提示） | 只是名字带业务色彩，样式通用 |
| **本来就是死的** | `.accent`（视图里用了 22 次的空 div，CSS 里没有这条规则，无任何视觉效果） | 抄的时候别带它 |

**它不是**：没有 12 栏栅格系统、没有 npm 包 / 构建流程、没有暗色模式、没有图标字体（图标是内联 SVG）、
没有 IE 兼容。交互层也没有「组件类」那种 API，一律靠 `data-*` 属性声明，只额外暴露几个工具函数（见 6.4）。

---

## 二、三步接入

### 1. 复制文件

```
your-project/
├── assets/
│   ├── css/app.css
│   └── js/app.js
└── index.html
```

### 2. 引入

```html
<link rel="stylesheet" href="assets/css/app.css">
<!-- 可选：给 toast / 进度条一个挂载点，JS 找不到会自动创建 -->
<div class="toast-host" aria-live="polite"></div>
<script src="assets/js/app.js" defer></script>
```

`app.js` 必须用 `defer`（它在 `DOMContentLoaded` 之后初始化）。

若你要用「无刷新提交」，还要告诉脚本登录页地址（登录失效时跳转用）：

```html
<meta name="login-url" content="/login">
```

### 3. 换肤（可选）

所有颜色、圆角、阴影都走 CSS 变量，在自己的样式表里覆盖即可，不用改 `app.css`：

```css
:root {
    --primary: #0f766e;        /* 主色 */
    --primary-hover: #115e59;
    --primary-soft: #ccfbf1;   /* 主色浅底（hover 背景、选中态） */
    --radius: 8px;             /* 卡片圆角，默认 16px */
}
```

完整变量清单见第八节。

---

## 三、页面骨架

这套样式假定了一个「左侧栏 + 顶栏 + 内容区」的后台布局。**只要类名对得上就能用，是不是 PHP 无所谓。**

```html
<body>
<div class="layout">

    <!-- 左侧导航 -->
    <aside class="sidebar">
        <div class="brand">
            <span class="logo">…图标…</span>
            <span class="brand-text">系统名称</span>
        </div>

        <div class="nav-group">业务中心</div>            <!-- 分组标题，小字灰色 -->
        <a class="nav-item active" href="/">             <!-- active 表示当前页 -->
            <svg class="icon" viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="…"/></svg>
            <span>工作台</span>
            <span class="nav-badge">3</span>             <!-- 可选：右侧数字角标 -->
        </a>
        <a class="nav-item" href="/customers">…</a>

        <div class="sidebar-foot">v1.0 · SQLite</div>     <!-- 贴底的小字 -->
    </aside>

    <!-- 右侧主体 -->
    <div class="main">
        <header class="topbar">
            <div class="page-title">客资管理</div>
            <span class="scope-tag">数据范围：全部</span>
            <div class="spacer"></div>                    <!-- 撑开，把后面的内容推到右边 -->
            <div class="user-chip">
                <span class="avatar">张</span>
                <span class="user-chip-text">张三 <span class="text-muted">· 销售</span></span>
            </div>
        </header>

        <main class="content">
            <!-- 页面内容放这里 -->
        </main>
    </div>

</div>
</body>
```

**效果**：`.layout` 是 flex 容器；`.sidebar` 固定 244px、`position: sticky` 吸顶、自身可滚动；
`.main` 占满剩余宽度；`.topbar` 吸顶白底 + 下边框；`.content` 是带 padding 的灰底内容区。

**响应式**（两个断点，改的话在 `app.css` 末尾）：

| 断点 | 变化 |
| --- | --- |
| `≤ 1180px` | `grid-4` / `grid-5` 降为 2 列，`grid-side` 变单列 |
| `≤ 900px` | 侧边栏横过来变成顶部横向导航（隐藏品牌与分组标题），所有栅格变单列，表单变单列，Toast 移到底部 |

---

## 四、组件速查

| 组件 | 类名 | 效果 |
| --- | --- | --- |
| 页面标题 | `.page-head` | h1 + 说明文字 + 右侧按钮，底部留白 |
| 卡片 | `.card` `.card-head` `.card-body` | 白底、圆角 16px、边框；`overflow: hidden` |
| 卡片变体 | `.card--chart` | 放开 `overflow`，图表浮层需要 |
| 紧凑卡片 | `.card-body.tight` | 去掉内边距，给表格满宽用 |
| 栅格 | `.grid` + `.grid-2/3/4/5` `.grid-side` | `grid-side` = 内容 + 360px 侧栏 |
| 统计卡 | `.stat` + `.blue/.green/.amber/.violet/.red/.slate` | 顶部 3px 彩色条，`label` / `value` / `hint` |
| 按钮 | `.btn` + 变体 | 胶囊形白底蓝字；`primary` 实心、`danger` 红、`ghost` 无边框、`outlined` 灰、`sm` 小号、`block` 满宽 |
| 徽标 | `.badge` + `.badge-blue/green/amber/violet/red/slate` | 彩色浅底药丸，用于状态/优先级 |
| 标签 | `.tag` | 白底描边药丸，中性信息 |
| 表格 | `.table-wrap` > `table.table` | 斑马 hover、表头吸边；外层负责横向滚动 |
| 单元格 | `.cell-main` `.cell-sub` | 主文字加粗 + 下方灰色小字（两行单元格） |
| 操作列 | `.actions` | 表格里按钮横排自动换行 |
| 列宽 | `.nowrap` `.col-grow` | 不换行；`col-grow` 让长文本列吸收余宽 |
| 合计行 | `tfoot th` | 灰底加粗；`tr.row-active` 高亮当前筛选行 |
| 表单栅格 | `.form-grid` > `.field` | 两列；`.full` 跨整行 |
| 字段 | `.field label/.req/.tip/.err` | 标签、红色星号、说明、错误文字 |
| 错误态 | `.has-error` | 输入框边框变红 |
| 筛选栏 | `.filter-bar` > `.f-item` | 横向排列、自动换行的筛选控件组；`.f-item.grow` 占满剩余；`.f-actions` 靠右 |
| 提示条 | `.alert` + `.alert-success/error/info/warning` | 浅底 + 同色边框的提示块 |
| 分页 | `.pagination` | `a` 可点、`.active` 当前页、`.disabled` 禁用、`.ellipsis` 省略号 |
| 空状态 | `.empty` > `.big` | 居中大图标 + 文案 |
| 键值列表 | `.kv-list` > `.kv` | 虚线分隔的「键 —— 值」两栏列表 |
| 描述列表 | `.desc` > `.row` > `.k` / `.v` | 详情页的信息网格；`.row.full` 跨整行 |
| 时间线 | `.timeline` > `.item` | 左侧竖线 + 圆点，`green/amber/red/slate` 改圆点颜色 |
| 漏斗 | `.funnel` > `.row` | 名称 + 进度条 + 数值 |
| 柱状图 | `.bar-chart` > `.col` | 底部对齐的柱状图；`.stack` 内叠 `.b1`/`.b2` 两层 |
| 折线图 | `.trend-plot` + `.trend-line` | 柱状图叠加一条 SVG 折线（见 5.4） |
| 图表浮层 | `.chart-hit` + `.chart-tip` | 悬停/聚焦显示数值浮层（见 5.4） |
| 权限勾选 | `.perm-grid` > `label` | 自适应多列勾选网格 |
| 行内表单 | `details.inline-form` > `summary` | 点按钮展开的浮层表单（表格行内编辑） |
| 登录页 | `.auth-wrap` `.auth-card` | 居中卡片式登录页 |
| Toast | `.toast-host` | 右上角浮层容器，`≤900px` 时移到底部 |
| 确认弹窗 | `.modal-mask` `.modal` | 由 JS 动态生成，HTML 里不用写 |
| 顶部进度条 | `.nav-progress` | 由 JS 动态生成，HTML 里不用写 |

---

## 五、常用片段

### 5.1 卡片 + 统计卡

```html
<!-- 统计行 -->
<div class="grid grid-4" style="margin-bottom:16px">
    <div class="stat blue">
        <div class="label">客资总量</div>
        <div class="value">128</div>
        <div class="hint">区间新增 42 条</div>
    </div>
    <div class="stat green">
        <div class="label">已成交</div>
        <div class="value">36</div>
        <div class="hint">转化率 28.1%</div>
    </div>
</div>

<!-- 普通卡片 -->
<div class="card">
    <div class="card-head">
        <span>标题</span>
        <div class="spacer"></div>
        <span class="tag">右侧说明</span>
    </div>
    <div class="card-body">
        内容
    </div>
</div>
```

> `.stat` 的彩色条来自 `::before` 伪元素，**不要**再写 `<div class="accent"></div>`（原项目里的残留，无任何效果）。

### 5.2 表格

```html
<div class="card">
    <div class="card-body tight">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th class="nowrap col-grow">客户</th>
                    <th class="nowrap">状态</th>
                    <th class="nowrap">操作</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td class="col-grow">
                        <div class="cell-main"><a href="#">张三</a></div>
                        <div class="cell-sub">星辰科技 · #12</div>
                    </td>
                    <td class="nowrap"><span class="badge badge-green">已成交</span></td>
                    <td>
                        <div class="actions">
                            <a class="btn btn-sm" href="#">详情</a>
                            <button class="btn btn-sm btn-danger" type="button">删除</button>
                        </div>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
```

**列宽技巧**：表格是 `width:100%` + 自动布局，浏览器会把余宽**平均分给每一列**，短列会被撑得很宽。
给长文本列加 `.col-grow`（`width:100%`）让它吸收余宽，其余列加 `.nowrap` 保持内容宽度。

### 5.3 表单 + 筛选栏

```html
<!-- 普通表单：两列栅格 -->
<form method="post" class="card">
    <div class="card-body">
        <div class="form-grid">
            <div class="field">
                <label>客户姓名 <span class="req">*</span></label>
                <input type="text" name="name" required maxlength="60">
                <div class="tip">留空时默认与联系人一致</div>
            </div>
            <div class="field full">
                <label>备注</label>
                <textarea name="remark" rows="3"></textarea>
                <div class="err">最多 500 字</div>
            </div>
        </div>
        <button class="btn btn-primary mt-16" type="submit">保存</button>
    </div>
</form>

<!-- 筛选栏：多个条件横排，自动换行 -->
<form class="filter-bar" method="get" action="/list">
    <div class="f-item grow">
        <label>关键字</label>
        <input type="search" name="keyword">
    </div>
    <div class="f-item">
        <label>状态</label>
        <select name="status">
            <option value="">全部</option>
            <option value="done">已完成</option>
        </select>
    </div>
    <div class="f-actions">
        <button class="btn btn-primary" type="submit">查询</button>
    </div>
</form>
```

### 5.4 图表 + 悬停浮层

浮层由 CSS 控制显隐（`:hover` / `:focus-visible`），JS 只负责把贴边的浮层往回收。
所以**脚本没加载时悬停依然能看到数值**。

```html
<div class="card card--chart">          <!-- 必须加 card--chart，否则卡片 overflow:hidden 会裁掉浮层 -->
    <div class="card-body">
        <div class="trend-plot" data-chart="demo">   <!-- 作为浮层的水平收敛边界 -->

            <!-- 可选：折线。坐标用 0~100 百分比，配 non-scaling-stroke 使线宽不被拉伸 -->
            <svg class="trend-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <polyline points="3.1,80 28.1,60 53.1,40 78.1,20 96.9,10"
                          vector-effect="non-scaling-stroke"></polyline>
            </svg>

            <!-- 每一天/每个数据点一列。整列都是悬停热区 -->
            <div class="trend-col chart-hit" tabindex="0">
                <span class="trend-bar" style="height:60%"></span>   <!-- 高度百分比，is-zero 表示空值 -->
                <span class="chart-tip" role="tooltip">
                    <span class="tip-head">2026-09-01<em>周二</em></span>
                    <span class="tip-row"><i>成交数量</i><b>3 单</b></span>
                    <span class="tip-row"><i>较前一日</i><b class="up">+2 ↑</b></span>  <!-- up 绿 / down 红 / flat 灰 -->
                </span>
            </div>

        </div>
        <div class="trend-axis">
            <span>2026-09-01</span>
            <span class="trend-legend"><i></i>7 日移动平均</span>
            <span>2026-09-16</span>
        </div>
    </div>
</div>
```

配套的图例与摘要：

```html
<div class="chart-summary">
    <div class="chart-stat"><span class="k">区间成交</span><span class="v">15 单<span class="sub">09-05 峰值</span></span></div>
</div>
```

**结构与注意点**：

| 要求 | 说明 |
| --- | --- |
| `.chart-hit` 必须能包住 `.chart-tip` | 浮层用 `position: absolute`，`.chart-hit` 是它的定位参照 |
| 整列作为热区 | `.trend-col` 占满绘图区高度，柱子细也能指到 |
| 卡片要 `.card--chart` | 否则 `.card` 的 `overflow: hidden` 会把上下溢出的浮层切掉 |
| `tabindex="0"` | 键盘 Tab 聚焦即显示，配合 `:focus-visible` |
| `data-chart` 容器 | JS 用它作为浮层的水平收敛边界；不加的话 `closest` 找不到就不做收敛 |

### 5.5 提示条与空状态

```html
<div class="alert alert-success">保存成功</div>
<div class="alert alert-error">表单校验未通过</div>
<div class="alert alert-warning">尚未安装数据库</div>
<div class="alert alert-info">这是一条说明</div>

<div class="empty">
    <div class="big">📇</div>没有符合条件的数据
</div>
```

---

## 六、JS 交互层

### 6.1 它做什么

`app.js` 是**渐进增强**层：全部用 `data-*` 属性声明，脚本失效时页面退回传统整页提交，功能不受影响。

| 能力 | 说明 |
| --- | --- |
| 无刷新提交 | 拦截 `form[data-ajax]`，`fetch` 后按服务端指令局部刷新或跳转 |
| 局部刷新 | 只替换 `data-list-*` 标记的区域，保留滚动位置与筛选状态 |
| 筛选实时化 | `form[data-autosubmit]` 条件变更即查询（关键字输入防抖 520ms） |
| 省级市联动 | `data-area-province` / `data-area-city`（按 `data-area-group` 分组收敛） |
| 自定义确认弹窗 | `data-confirm`，替代原生 `confirm` |
| 字段级错误定位 | 服务端返回 `errors` 对象时，标红控件 + 就地显示原因 + 滚动聚焦 |
| Toast 轻提示 | 顶部/底部浮层，跨页跳转的提示先暂存再弹出 |
| 顶部进度条 | AJAX 请求期间显示 |
| 图表悬停 | `.chart-hit` 的边缘收敛与上下翻转 |
| 登录失效处理 | 401 / 419 时提示并跳登录页 |

### 6.2 声明式约定

| 写法 | 效果 |
| --- | --- |
| `<form data-ajax="redirect">` | 提交成功后跳转到服务端返回的地址（**默认行为**） |
| `<form data-ajax="list">` | 提交成功后只刷新本页列表区域（页面需有 `data-list-*` 标记，否则退化为整页跳转） |
| `<form data-ajax="reload">` | 提交成功后整页刷新 |
| `<form data-ajax="stay">` | 只弹提示，不跳转、不刷新 |
| `<form data-confirm="确认删除？">` | 提交前弹自定义确认框 |
| `data-confirm-title` / `data-confirm-ok` / `data-confirm-danger` | 弹窗标题 / 按钮文字 / 红色危险按钮。写在提交按钮上可覆盖表单级设置 |
| `<form data-autosubmit>` | 筛选表单，条件变化自动提交 |
| `data-list-head` / `data-list-chips` / `data-list-results` | 标记可被局部替换的区域（三者可单独存在） |
| `data-area-province` / `data-area-city` / `data-area-group` | 省市级联下拉 |
| `data-chart` + `.chart-hit` | 图表悬停浮层 |
| `data-flash-alert` | 服务端渲染的提示，由 JS 收编为 Toast 并移除原节点 |
| `<a data-no-ajax>` | 该链接不走局部刷新 |
| `<meta name="login-url" content="/login">` | 登录失效 / 退出登录的跳转目标 |

### 6.3 后端契约（关键）

脚本只认这套 JSON，**其他语言/框架按这个返回即可**（PHP / Node / Python 都行）。
服务端判断是不是 AJAX 请求：请求头带 `X-Requested-With: XMLHttpRequest` 或 `Accept` 含 `application/json`。

```jsonc
// 成功，需要跳转
{ "ok": true, "redirect": "/customers/12" }

// 成功，顺便提示一句（跳转后弹出）
{ "ok": true, "message": "客资已删除", "redirect": "/customers" }

// 成功，只提示不跳转
{ "ok": true, "message": "个人资料已更新" }

// 校验失败：HTTP 422。errors 是「字段名 => 提示」，字段名要能对上表单控件的 name
{
  "ok": false,
  "message": "姓名不能为空；手机号格式不正确",
  "errors": { "name": "姓名不能为空", "phone": "手机号格式不正确" }
}
```

补充约定：

- **HTTP 401 / 419** → 前端视为登录态失效，提示后跳 `login-url`，所以不要用这两个状态码表达业务错误。
- **返回非 JSON**（例如调试页、500 错误页）→ 前端会自动退回传统整页提交，不会白屏。
- `errors` 若返回**数组**而不是对象，前端无法定位字段，只会弹一句合并后的提示。

### 6.4 主动调用的 API

```js
CRM.toast('success', '已保存');            // type: success | error | warning | info
CRM.toast('error', '出错了', 8000);         // 第三参数：停留毫秒

const ok = await CRM.confirm('确认删除？', {
    title: '删除角色', okText: '删除', danger: true
});

await CRM.refreshList(location.href);       // 手动局部刷新当前页
CRM.progress.start();                       // 顶部进度条
CRM.progress.done();
```

---

## 七、搬到新项目的检查清单

1. **改 `:root` 变量**换配色，不要改 `app.css` 里的字面量颜色。
2. **删掉用不到的业务组件**（`.stat` 色系、`.funnel`、`.timeline`、`.area-tag`、`.live-hint`、`.chart-*`），
   能减掉三分之一体积。
3. **删掉 `.accent` 相关标记**（本来就无效）。
4. 如果不用无刷新交互，**只引 `app.css` 即可**，不引 `app.js` 时页面按传统表单工作。
5. 如果要无刷新，**后端必须实现 6.3 的 JSON 契约**，否则请求会退化成整页提交（不会报错，只是失去无刷新）。
6. 资源路径带版本号避免缓存：`app.css?v=文件修改时间`（原项目用 `filemtime`）。
7. 验证移动端：宽度到 900px 以下侧边栏会变横向导航，如果导航项多会横向滚动。

---

## 八、CSS 变量清单

```css
:root {
    /* 底色与文字 */
    --bg: #f8f9fa;              /* 页面背景 */
    --panel: #ffffff;           /* 卡片背景 */
    --border: #dadce0;          /* 输入框边框 */
    --border-soft: #e8eaed;     /* 分割线、卡片边框 */
    --text: #202124;
    --text-soft: #5f6368;       /* 次要文字 */
    --text-mute: #80868b;       /* 更浅的辅助文字 */

    /* 主色与语义色（每个都有对应的 -soft 浅底版本） */
    --primary: #1a73e8;
    --primary-hover: #1b66c9;
    --primary-soft: #e8f0fe;
    --success: #188038;
    --success-soft: #e6f4ea;
    --warning: #b06000;
    --warning-soft: #fef7e0;
    --danger: #d93025;
    --danger-soft: #fce8e6;
    --violet: #673ab7;
    --violet-soft: #f2ebfa;

    /* 圆角与阴影 */
    --radius: 16px;             /* 卡片 */
    --radius-sm: 8px;           /* 输入框 */
    --radius-pill: 999px;       /* 按钮、徽标 */
    --shadow-1 / --shadow-2 / --shadow-3;   /* 三级阴影 */

    --font: Roboto, -apple-system, "PingFang SC", "Microsoft YaHei", sans-serif;
}
```

---

## 九、已知限制

- **没有暗色模式**，所有颜色是浅色底写死的（改的话主要是 `--bg` / `--panel` / `--text` 三组）。
- **没有 CSS 预处理**，纯手写 CSS，没有嵌套和 mixin。
- **按钮是胶囊形**（`--radius-pill`），想改成方角要同时盖 `.btn` 与 `.badge` / `.tag`。
- **表格依赖 `.table-wrap` 才能横向滚动**，忘了包的话窄屏会撑破布局。
- **`.card` 默认 `overflow: hidden`**（用于裁剪圆角处的表格行背景），
  任何需要向上溢出的浮层都要加 `.card--chart` 之类放开，否则会被切掉。
- **响应式只有两个断点**，复杂的自适应布局要自己补。
- `app.js` 里的 toast 暂存用了 `sessionStorage` 的固定键 `crm:flash`，
  同域下多套系统并存理论上会串，改个前缀即可。
- 图标全部是内联 SVG 的 `path`，没有图标组件；换图标要自己填 `d`。
