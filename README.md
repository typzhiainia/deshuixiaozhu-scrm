<div align="center">

# 得水小筑 · 客户管理系统（SCRM）

**面向电销团队的轻量级开源客户管理系统（CRM），开箱即用，零框架、零依赖。**

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![Database](https://img.shields.io/badge/Database-SQLite%20%7C%20MySQL-4479A1?logo=mysql&logoColor=white)
![Zero Dependencies](https://img.shields.io/badge/Dependencies-Zero-10B981)
![Version](https://img.shields.io/badge/Version-v1.4.0-2563EB)

[功能概览](#功能概览) · [技术栈](#技术栈与环境要求) · [快速开始](#快速开始) · [生产部署](#四生产部署) · [在线更新](#十二版本升级与在线更新)

</div>

---

专为电销与中小销售团队设计的开源 SCRM，覆盖「获客 → 分配 → 外呼录音 → 跟进质检 → 合同回款」完整业务闭环，数据私有化部署、零外部框架依赖：

- **客户与公海全流程**：录入 / CSV 导入 / Webhook 自动接收 → 轮询·负载·归属地自动分配 → 公海池与超时未首呼回收 → 跟进话术与提醒 → 标签与查重合并
- **通话录音与质检**：配套五 Tab 安卓 App（支持多品牌录音目录预设、断网退避重试、锁域名与正式签名），在线播放、AI 分析生成跟进、敏感词预警与意向词自动打标签
- **防飞单与团队权限**：三级数据范围（全部 / 本部门 / 本人）、手机号脱敏开关、完整操作与登录日志
- **产品与合同闭环**：产品目录管理、合同明细自动汇总、回款进度登记与 30 天内到期提醒
- **自动化与开放接入**：通用线索 Webhook（密钥鉴权）、企业微信 / 钉钉 / 飞书群机器人推送、数据库自动备份与双源在线更新

## 代码仓库

| 平台 | 地址 |
| --- | --- |
| GitHub | <https://github.com/typzhiainia/deshuixiaozhu-scrm> |
| CNB（云原生构建） | <https://cnb.cool/centosclub/scrm> |

## 技术栈与环境要求

| 层级 | 技术选型 | 说明 |
| --- | --- | --- |
| **后端** | 原生 PHP 8.0+（推荐 8.1+） | 零框架、零 Composer 依赖，基于 PDO 预处理查询 |
| **数据库** | SQLite（默认，开启 WAL）/ MySQL 5.7+ / 8.0+ | SQLite 零配置即装即用，支持平滑切换 MySQL |
| **前端** | 原生 HTML / CSS / JavaScript | 内置轻量 `ui-kit`，无 Node/Webpack 构建步骤 |
| **多端** | Android App（五 Tab）/ 微信小程序 | 提供 JSON API、安卓端录音同步与跟进工作台 |
| **打包与更新** | GitHub Actions / 双源更新器 | 打 Tag 自动打包 `scrm.zip` 与签名 APK，支持官方源与 GitHub 直连 |

**PHP 必需扩展**：`pdo_sqlite`（默认）或 `pdo_mysql`、`mbstring`、`session`、`curl`（在线更新 / 群通知）、`zip`（在线更新）。

## 功能概览

| 模块 | 能力 |
| --- | --- |
| 客户录入与标签 | 完整客户资料、自定义标签（最多 10 个，支持筛选与导入）、手机号查重与归属地识别 |
| 查重与合并 | `/customers/duplicates` 按手机号/微信号分组检测，事务内迁移跟进、日志、录音并合并标签与成交金额 |
| 批量导入与操作 | 上传 CSV 自动映射表头（兼容 UTF-8 / GBK）、去重跳过；勾选多条批量分配、回收、改状态/优先级 |
| 线索 Webhook | `POST /api/webhooks/leads`（`X-Webhook-Secret` 鉴权）自动接外部表单/广告线索，支持去重与自动分配 |
| 自动分配与公海 | 支持轮询 / 最少负载 / 归属地匹配部门自动派单；支持每日领取上限、超期回收与**新线索超时未首呼回收** |
| 防飞单与安全 | 后台一键开启手机号脱敏（`138****8001`），完整操作日志与登录日志，Token 仅存客户端 |
| 快捷跟进与提醒 | 列表直达「写跟进」弹窗（内置常用话术）；提醒中心集中展示今日待跟进、已逾期、回收预警与角标 |
| 通话录音与质检 | 安卓端自动上传与重试队列、在线播放、AI 摘要生成跟进；内置**质检敏感词预警**与**意向词自动打标签**（零 LLM 依赖） |
| 群机器人通知 | 零依赖接入企业微信 / 钉钉 / 飞书群机器人，自动推送新线索、敏感词预警与公海回收通知 |
| 产品管理 | `/products` 维护产品名称、编码/SKU、分类、单价、单位与上下架状态 |
| 合同与回款 | `/contracts` 支持关联客户、选择产品明细自动汇总金额、登记回款进度（回满自动完工）与 **30 天内到期提醒** |
| 统计与通话看板 | 转化漏斗、渠道来源、归属地分布、员工业绩排行、导出 CSV，以及**电销通话统计看板**（通次、有效率、总时长、质检预警） |
| 安卓 App | 五 Tab 底部导航（工作台 / 客户与公海 / 提醒 / 录音与重试 / 我的），支持多品牌目录预设、锁域名打包与正式签名 |
| 备份与在线更新 | `bin/backup.php` 支持 SQLite/MySQL 压缩轮转备份；支持「官方更新中心」与「GitHub Release」双源一键升级 |
| 角色权限与演示数据 | 角色自由勾选权限点，三级数据范围隔离；正式使用前可一键清除演示数据 |
| 个人中心 | 个人资料维护、修改密码、今日领取额度与个人业绩概览 |

## 快速开始

### 1. 在 CNB 云端运行（无需本地环境）

仓库内置了 `.cnb.yml`，可直接使用 CNB 云原生开发环境：

1. 在 CNB 仓库页面点击「启动客户管理系统」
2. 环境启动后会自动建库（`admin / admin123`，含演示数据）并拉起服务
3. 预览地址：将环境变量 `CNB_VSCODE_PROXY_URI` 中的 `{{port}}` 替换为 `8000`

若需在终端手动启动：

```bash
php bin/install.php                                  # 首次运行，自动建库
php -S 0.0.0.0:8000 -t public public/router.php      # 启动服务
```

> 服务必须监听 `0.0.0.0`；监听 `127.0.0.1` 的服务无法通过端口预览访问。

### 2. 本地启动开发服务器

```bash
php -S 0.0.0.0:8000 -t public public/router.php
```

浏览器访问 <http://localhost:8000>。

### 3. 安装

**方式一：Web 安装向导（推荐）**

首次访问会自动跳转到 `/install`，填写管理员账号密码即可完成安装。

**方式二：命令行安装**

```bash
php bin/install.php                                # admin / admin123，含演示数据
php bin/install.php myadmin mypassword --no-demo   # 自定义账号，不含演示数据
```

安装会创建：数据表结构、3 个内置角色、3 个部门、管理员账号；勾选演示数据时额外生成 6 个员工账号与 80 条示例客户。

### 4. 演示账号

| 账号 | 密码 | 角色 | 数据范围 |
| --- | --- | --- | --- |
| `admin` | `admin123` | 系统管理员 | 全部数据 |
| `manager01` | `123456` | 销售主管 | 本部门数据 |
| `sales01` | `123456` | 销售顾问 | 本人数据 |

> 生产环境请立即修改默认密码。正式投入使用前，可在「系统设置 → 演示数据」中**一键清除演示数据**（不会影响管理员账号和正式录入的数据），清除后登录页的演示账号提示将自动隐藏。演示客户的联系电话均为**模拟号码**（如 `138 00XX XXXX`），仅用于演示归属地识别与统计。


## 四、生产部署

### Nginx

```nginx
server {
    listen 80;
    server_name crm.example.com;
    root /path/to/crm/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass   127.0.0.1:9000;
        fastcgi_index  index.php;
        fastcgi_param  SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include        fastcgi_params;
    }
}
```

### Apache

`public/.htaccess` 已内置重写规则，只需将站点根目录指向 `public/`，并开启 `mod_rewrite`。

> 安全提示：请务必把站点根目录指向 `public/`，避免 `config/`、`storage/` 目录被直接访问。

### 切换 MySQL

编辑 `config/config.php`：

```php
'database' => [
    'driver' => 'mysql',
    'mysql'  => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'crm',
        'username' => 'root',
        'password' => 'your-password',
        'charset'  => 'utf8mb4',
    ],
],
```

创建数据库后重新执行 `php bin/install.php` 即可（会自动执行 `database/schema.mysql.sql`）。

### 定时任务

自动回收超期未跟进的客资：

```bash
crontab -e
0 2 * * * /usr/bin/php /path/to/crm/bin/auto-recycle.php >> /path/to/crm/storage/recycle.log 2>&1
```

## 五、目录结构

```
├── .cnb.yml                 # CNB 云原生开发配置（一键云端启动）
├── bin/
│   ├── install.php          # 命令行安装
│   ├── upgrade.php          # 增量升级：补齐表结构并回填历史数据
│   ├── build-phone-data.php # 重新生成号段归属地数据文件
│   ├── auto-recycle.php     # 自动回收定时任务
│   └── analyze-recordings.php # 批量处理待分析的通话录音
├── docs/
│   └── ui-guide.md          # UIKit 使用指南（设计令牌 / 组件类名 / 交互增强与报表图表）
├── data/                    # 号段归属地数据（构建产物，运行时只读）
│   ├── phone_codes.php      #   省份 / 城市 / 运营商字典
│   └── phone_area.dat       #   号段索引，定长记录 + 二分查找
├── config/
│   ├── config.php           # 应用与业务规则配置
│   └── permissions.php      # 权限点定义
├── database/
│   ├── schema.sqlite.sql
│   └── schema.mysql.sql
├── public/                  # Web 入口（站点根目录）
│   ├── index.php
│   ├── router.php           # PHP 内置服务器路由
│   ├── .htaccess
│   └── ui-kit/              # 独立 UI 套件 + 纯静态组件预览页（可整包搬运到别的项目）
│       ├── css/tokens.css   # 设计令牌（色彩 / 字阶 / 间距 / 阴影 / 图表变量）
│       ├── css/uikit.css    # 组件与工具类样式（@layer kit + kit- 前缀隔离）
│       ├── js/uikit.js      # 前端渐进增强（无刷新提交 / Toast / 弹窗 / 局部刷新）
│       ├── js/report-charts.js # 统计报表 Chart.js 交互图表与 PNG 导出
│       └── vendor/chart.umd.min.js # 本地离线版 Chart.js（零 CDN 依赖）
├── routes/web.php           # 路由定义
├── src/
│   ├── bootstrap.php        # 引导与自动加载
│   ├── Controllers/         # 控制器
│   ├── Models/              # 数据模型
│   ├── Services/            # 业务服务（客资分配/回收/流转）
│   └── Support/             # 基础设施（Database / Auth / Acl / Router / Installer / Validator）
├── storage/                 # SQLite 数据文件、日志、通话录音文件
├── views/                   # 视图模板
└── miniprogram/             # 微信小程序端（登录 / 客资列表 / 批量导入）
```

## 十三、小程序端与 JSON API

`miniprogram/` 内置一个功能与 PC 端对齐的小程序端（工作台、客资列表/详情、跟进录入、状态流转、领取/分配/回收、跟进提醒、跟进记录、报表、批量导入、个人中心），通过 `miniprogram/config.js` 中的 `BASE_URL` 指向后端。后端提供 Token 鉴权的 JSON API（与 Web 端共用同一套权限与数据范围）：

| 接口 | 方法 | 说明 |
| --- | --- | --- |
| `/api/login` | POST | `{username, password}` → `{token, user, permissions}` |
| `/api/logout` | POST | 注销并使 token 失效 |
| `/api/dashboard` | GET | 工作台统计（总量/待跟进/成交金额/公海/提醒数） |
| `/api/customers` | GET | 客资列表，支持 `keyword/status/scope/page/per_page` |
| `/api/customers/{id}` | GET | 客资详情 + 跟进记录 + 流转日志 + 可操作权限 |
| `/api/customers/{id}/followups` | POST | 新增跟进记录（`content` 必填） |
| `/api/customers/{id}/status` | POST | 状态流转（`deal` 可带 `deal_amount`） |
| `/api/customers/{id}/priority` | POST | 调整优先级 |
| `/api/customers/{id}/claim` | POST | 领取公海客资（每日限额与 Web 端一致） |
| `/api/customers/{id}/assign` | POST | 分配 / 转交 |
| `/api/customers/{id}/recycle` | POST | 回收至公海 |
| `/api/followups` | GET | 跟进记录列表（支持 `keyword`、分页） |
| `/api/reminders` | GET | 跟进提醒（今日/逾期/回收预警三清单） |
| `/api/reports` | GET | 简版报表（状态分布/转化率/员工业绩） |
| `/api/profile` | GET | 个人信息 |
| `/api/profile/password` | POST | 修改密码（`old/new/confirm`） |
| `/api/users/assignable` | GET | 可分配员工（用于导入归属选择） |
| `/api/customers/import` | POST | multipart 上传 `file` + `owner_mode`（`assigned_to`）→ 导入报告 |
| `/api/recordings` | POST | multipart 上传录音，字段 `file` + `phone` / `call_time` / `duration` / `direction` / `customer_id` / `call_id` / `transcript` |
| `/api/recordings` | GET | 录音列表，支持 `keyword / customer_id / user_id / status / direction / date_from / date_to / page / per_page` |
| `/api/recordings/{id}` | GET | 录音详情 + AI 分析结果 |
| `/api/recordings/{id}/audio` | GET | 播放 / 下载录音（支持 HTTP Range） |
| `/api/recordings/{id}/transcript` | POST | 推送转写文本并触发分析，body：`{transcript}` |

鉴权方式：登录后所有请求带 `X-Api-Token: <token>` 请求头（不支持 Cookie 的客户端也可用 `?access_token=` 参数）。token 存于 `users.api_token`，重新登录会覆盖旧 token。

### 兼容性限制与注意事项

- **HTTPS 必需**：小程序正式环境要求 `BASE_URL` 为 HTTPS 域名，并在微信公众平台配置 request / uploadFile 合法域名；本地调试可用 `http://127.0.0.1:8000` 并勾选开发者工具「不校验合法域名」。
- **文件来源**：小程序无法访问手机本地文件系统，批量导入需先通过 `wx.chooseMessageFile` 从微信聊天记录选取 CSV。
- **多端并存**：token 存于 `user_tokens` 表，同一账号可在多台设备同时登录，各自持有独立 token；单设备退出只注销自己的 token。token 有效期 30 天，过期需重新登录；历史单设备 token（`users.api_token`）会自动迁移。
- **无 Cookie / CSRF**：API 不依赖 Session Cookie 与 CSRF Token，但会话数据范围、权限校验与 Web 端完全一致。

## 十四、安卓录音同步 App

目录 `android/`，面向小米手机：业务员用系统拨号器通话，App 监听系统通话录音目录
`MIUI/sound_recorder/call_rec`，新录音写完后自动上传到服务器（`POST /api/recordings`）。

### 使用步骤

1. 手机开启「设置 → 通话 → 通话录音 → 自动录音」
2. 在 GitHub Actions 的 `Build Android APK` 任务中下载产物 `crm-recorder-apk` 并安装
3. 打开 App，填写服务器地址、网页版同一套账号密码，授予「所有文件访问」权限
4. 点击「开始同步」；并在系统中允许本 App 自启动、电池无限制

### 说明

- 登录账号需拥有 `recording.upload` 权限（默认「销售顾问」「销售主管」已具备）
- 只上传「开始同步」之后产生的录音；同一文件用哈希 `call_id` 去重，失败最多重试 5 次
- 号码、通话时间从录音文件名解析，时长从音频读取；呼入 / 呼出暂统一记为呼出
- 服务器需调大 PHP `upload_max_filesize` / `post_max_size`（默认仅 2M / 8M）
- 本地编译：安装 JDK 17 与 Android SDK 后，在 `android/` 下执行 `gradle assembleRelease`

## 六、权限模型

### 权限点（可在「角色权限」中勾选）

- **客户管理**：查看客户、录入客资、编辑客户资料、删除客户、分配客资给员工、回收客资到公海、领取公海客资、导出客户数据、批量导入客资
- **跟进管理**：查看跟进记录、新增跟进记录、删除跟进记录
- **录音管理**：查看通话录音、上传通话录音、AI 分析录音、删除通话录音
- **数据与报表**：查看统计报表、数据范围（本部门 / 全部）、查看操作日志
- **系统管理**：员工账号管理、角色与权限管理、系统参数设置

### 数据范围

数据范围由权限点推导，优先级为 `全部 > 本部门 > 本人`：

| 拥有权限 | 可见客资 |
| --- | --- |
| `data.all` 或超级管理员（`*`） | 全部客资 |
| `data.dept` | 本部门客资（按客资归属部门） + 公海池 |
| 默认 | 仅本人名下客资 + 公海池 |

### 关键约束

- 员工无 `customer.assign` 权限时，录入的客资自动归属本人，无法指定他人
- 主管仅能将客资分配给本部门员工
- 员工不能修改客资归属，归属变更必须走「分配 / 转交」并记录流转日志
- 客户状态只能按 `config/config.php` 的 `transitions` 规则流转，非法流转会被拒绝并提示
- 员工每日领取公海客资有上限（默认 5 条，可按员工单独设置）
- 领取使用乐观更新（`WHERE assigned_to IS NULL`），避免并发重复领取

## 七、业务规则配置

集中在 `config/config.php` 的 `business` 节点：

```php
'auto_recycle_days'   => 15,    // 超过 N 天未跟进自动回收
'claim_limit_per_day' => 5,     // 员工每日领取上限
'transitions'         => [ ... ],// 状态流转规则
'statuses'            => [ ... ],// 状态与颜色
'priorities'          => [ ... ],// 优先级
'channels'            => [ ... ],// 渠道来源
'intents'             => [ ... ],// 客户意向等级
'follow_types'        => [ ... ],// 跟进方式
```

### 通话录音配置

录音模块的存储与 AI 分析配置在 `recordings` 节点：

```php
'recordings' => [
    'storage_dir'          => BASE_PATH . '/storage/recordings',
    'max_mb'               => 100,
    'allowed_ext'          => ['m4a', 'amr', 'wav', 'mp3', 'aac', '3gp'],
    'auto_create_customer' => true,
    'ai' => [
        'auto_analyze'  => true,
        'auto_followup' => true, // 分析结果自动生成跟进记录
        'llm' => [
            'driver'   => 'none', // none / mock / http
            'endpoint' => '',
            'model'    => '',
            'api_key'  => '',
        ],
    ],
],
```

`driver = mock` 时返回固定分析结果，便于本地联调；  
`driver = http` 时按 OpenAI 兼容接口调用（`endpoint` + `model` + `api_key`）。

## 八、数据表说明

| 表 | 说明 |
| --- | --- |
| `departments` | 部门 |
| `roles` | 角色及权限（`permissions` 存 JSON） |
| `users` | 员工账号、角色、部门、每日领取上限、登录失败锁定 |
| `customers` | 客资主表（状态、优先级、归属、部门、最近/下次跟进时间等） |
| `followups` | 跟进记录（跟进人、时间、方式、状态、渠道、意向、备注） |
| `call_recordings` | 通话录音（客资关联、上传人、通话时间、录音文件、转写文本、AI 分析结果、跟进记录 ID） |
| `customer_logs` | 客资流转日志（录入、分配、转交、回收、领取、状态、优先级） |
| `operation_logs` | 系统操作日志 |

## 九、安全措施

- 密码使用 `password_hash`（bcrypt）存储
- 所有 SQL 使用 PDO 预处理，杜绝注入
- 全部 POST 请求校验 CSRF Token，登录后重新签发
- 连续登录失败自动锁定账号（可在 `config/security` 调整）
- 服务端对每一项操作做权限与数据范围双重校验（不依赖前端隐藏按钮）
- 输出统一经 `htmlspecialchars` 转义，防止 XSS

## 十、前端交互增强

`public/ui-kit/js/uikit.js` 是一层**渐进增强**脚本，不依赖任何前端框架，脚本失效时页面自动回退为传统整页提交，功能不受影响。后端仅需识别 `X-Requested-With` / `Accept: application/json` 即返回 JSON 指令。

页面上的声明式用法：

| 写法 | 效果 |
| --- | --- |
| `<form data-ajax="redirect">` | 无刷新提交，成功后跳转到服务端返回地址（默认） |
| `<form data-ajax="list">` | 无刷新提交，成功后只刷新列表区域，保留滚动位置与筛选状态 |
| `<form data-ajax="reload">` | 无刷新提交，成功后整页刷新 |
| `<form data-ajax="stay">` | 无刷新提交，只弹提示、不做跳转 |
| `<form data-confirm="文案">` | 使用自定义确认弹窗替代原生 `confirm`，也可写在提交按钮上 |
| `<form data-autosubmit>` | 筛选表单，条件变化即自动查询（关键字防抖 520ms） |
| `data-list-head` / `data-list-chips` / `data-list-results` | 声明可局部替换的列表区域 |
| `data-chart` + `.kit-chart-hit` | 纯 CSS/SVG 图表数据点：鼠标悬停或键盘聚焦时显示数值浮层 |
| `data-report-chart` + `data-export-chart` | 报表页 Chart.js 交互图表（支持局部刷新重绘与一键导出 PNG） |

配套的交互反馈包括：顶部加载进度条、右下角 Toast 轻提示（跨页面跳转的提示会先暂存再弹出）、提交按钮 loading 状态、校验失败抖动、以及被替换区域的淡入过渡。筛选条件变化使用 `replaceState` 覆盖历史记录，翻页才产生新的历史记录，避免"后退"需要连按多次。

### 实时筛选

所有列表页与报表的筛选表单都带 `data-autosubmit`：

- 下拉、日期变更即刷新，关键字输入防抖 520ms；
- 不再需要点击「查询」：按钮改为视觉隐藏的提交控件，只保留回车提交与无脚本兜底；
- 只替换列表区域、不重建表单本身，连续调整条件时不会丢失输入焦点。

报表页的「归属地省份 / 城市」是联动下拉：城市选项按省份分组一次性渲染，切换省份时在前端收敛显隐，不额外发请求，也不会留下「省份=山东、城市=杭州」这类自相矛盾的条件。

## 十一、号码归属地识别

### 识别方式

由 `App\Support\PhoneArea` 提供，依据是**号段（号码前 7 位）**到省份 / 城市的映射，同时给出运营商、区号与号段。

识别结果在客资**入库时**写入 `customers.phone_province` / `phone_city`，之后的筛选、分组统计与导出都走普通 SQL 索引，渲染列表时不再逐行解析号码。

### 数据来源与体积

数据由 `bin/build-phone-data.php` 从公开号段库生成：

```bash
php bin/build-phone-data.php              # 自动下载数据源后重新生成
php bin/build-phone-data.php phones.txt   # 使用本地数据源
```

- 数据源：<https://github.com/vla/ChinaMobilePhoneRegion>（MIT License，45.4 万条号段）
- 40 余万条号段直接落库体积过大，生成时做了两层压缩：
  1. **游程编码**：相邻号段归属地相同就合并，45.4 万条压到 11.9 万条（平均每条覆盖 3.79 个号段）；
  2. **定长记录**：省份 / 城市 / 运营商抽成字典，记录里只存字典下标。
- 产物 `data/phone_area.dat` 约 1.6MB，查找按记录号二分定位，单次查询只读几条记录，内存开销恒定。

### 已知限制

- 号段库有更新滞后：192（中国广电）、196（中国联通）等新号段在库中仍记在原运营商名下，`PhoneArea` 用一张已知修正表覆盖运营商，归属地仍以库为准。
- 只识别 11 位手机号（兼容 `+86`、空格与横线分隔）；座机、分机、位数不足的号码不识别，界面留空而不猜测。
- 号段库更新后可用 `php bin/upgrade.php --force` 全量重算历史客资的归属地。

## 十二、版本升级与在线更新

项目已接入得水小筑多产品更新中心（`https://data.centos.club`，产品标识 `scrm`），版本号维护在根目录 `version.json`。

### 现场配置保护（强烈建议）

`src/bootstrap.php` 会自动加载可选的 `config/config.local.php` 并递归覆盖 `config/config.php`。请将数据库账号、AI `api_key` 与自定义 `updates.server` 放在 `config/config.local.php`（已加入 `.gitignore`）。执行在线更新时，更新器也会自动跳过 `storage/`、`config/config.local.php` 以及**已存在的** `config/config.php`，防止覆盖现场配置。

### 在线更新（后台 / 命令行）

- **后台界面**：具备 `system.setting` 权限的管理员打开「系统参数 → 版本与在线更新」，点击「检查更新」；发现新版本后点击「立即更新」（会自动备份数据库与代码回滚包、校验 SHA-256、原子替换并执行 `bin/upgrade.php`）。
- **命令行**：
  ```bash
  php bin/update.php --check          # 检查最新版本
  php bin/update.php --apply          # 下载校验、备份、替换并升级
  php bin/update.php --from=scrm.zip  # 使用本地 ZIP 离线升级
  ```
- **环境变量**（可选，也可在 `config/config.local.php` 的 `updates` 段覆盖）：
  - `UPDATE_SERVER`：默认 `https://data.centos.club`
  - `UPDATE_TELEMETRY`：默认 `false`（启用后仅上报 `product=scrm`、随机站点哈希 ID 与版本号）

### 修改为自己的域名 / 更新源

> 文档与默认配置中的 `scrm.centos.club` / `data.centos.club` 为作者自用域名。自行部署或二开时，请在以下位置替换为你自己的域名：

1. **Web 在线更新源**：新建或编辑 `config/config.local.php`（升级时永不覆盖），覆盖 `updates` 段：
   ```php
   <?php
   return [
       'updates' => [
           'server'      => 'https://你的更新中心域名',          // 自建更新中心地址
           'github_repo' => '你的GitHub用户名/仓库名',           // GitHub Release 源
       ],
   ];
   ```
   也可以在后台「系统设置 → 版本与在线更新」下拉切换为 **GitHub Release** 源，或命令行使用 `php bin/update.php --source=github --check`。
2. **安卓 App 下载地址**：登录后台「**系统设置 → 安卓 App 版本与 APK 同步**」，上传 `.apk` 文件（会自动使用当前站点域名生成下载链接）或直接填写你自己的 `apk_url` 直链；也可点击「从 GitHub Release 一键同步最新 APK」。
3. **Web 服务器域名**：在 Nginx / Apache 站点配置里修改 `server_name` 为你自己的域名。
4. **安卓 App 登录地址**：用户在手机 App 首页「服务器地址」输入框中直接填写你自己的站点地址（如 `https://crm.example.com`）。

### 打包发布（维护者）

```bash
php bin/release-pack.php --out=dist/scrm.zip   # 本地生成并校验 scrm.zip（含 SHA-256）
```

仓库内置 `.github/workflows/release.yml`：更新 `version.json` 并推送对应 `v*` 标签（如 `v1.0.1`）时，GitHub Actions 会自动执行语法检查、测试套件、打包 `scrm.zip` 并上传至 GitHub Release；之后在更新中心后台切换到「得水小筑 SCRM」点击「拉取最新版」即可发布给全部实例。

### 增量表结构与数据回填

新增字段一律采用「只加列」的增量方式，升级不会改动已有数据：

```bash
php bin/upgrade.php            # 补齐表结构 + 回填号码归属地
php bin/upgrade.php --dry-run  # 只统计待处理数量
php bin/upgrade.php --force    # 忽略已有值，按最新号段库全量重算
```

应用启动时也会自动补齐缺失的列与索引（`App\Support\Schema`），所以即使忘记执行升级脚本，页面也不会因缺列而报错，只是历史数据的归属地暂时为空。
