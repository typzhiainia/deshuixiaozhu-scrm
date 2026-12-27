# 国内广告平台线索接入说明

系统已内置 5 个广告平台的线索回调适配器（零外部 SDK 依赖），统一在后台「**系统参数 → 广告平台线索接入**」填写开发者 `AppID` / `AppSecret` 并勾选启用即可。

## 支持平台与回调地址

| 平台 | 渠道标识 | 回调地址 | 响应成功标识 |
| --- | --- | --- | --- |
| 巨量引擎（抖音 / 飞鱼CRM） | `oceanengine` | `POST /api/webhooks/leads/oceanengine` | `{"code": 0, "message": "success"}` |
| 巨量本地推（抖音生活服务） | `douyin_local` | `POST /api/webhooks/leads/douyin_local` | `{"code": 0, "message": "success"}` |
| 百度（基木鱼 / 营销通） | `baidu` | `POST /api/webhooks/leads/baidu` | `{"errno": 0, "errmsg": "ok"}` |
| 腾讯广告（广点通） | `tencent` | `POST /api/webhooks/leads/tencent` | `{"code": 0, "msg": "success"}` |
| 快手磁力引擎 | `kuaishou` | `POST /api/webhooks/leads/kuaishou` | `{"result": 1, "message": "ok"}` |

## 官方开发者文档入口

### 1. 巨量引擎 / 飞鱼CRM / 巨量本地推（字节跳动）
- 入门指南：<https://open.oceanengine.com/labels/34>
- 开发者快速入门：<https://open.oceanengine.com/labels/7/docs/1696710498372623>
- 接口清单与 Scope 权限点：<https://open.oceanengine.com/labels/7/docs/1699352157034496>
- 线索 API 上报数据（new）：<https://open.oceanengine.com/docs/1696710647473167>
- **巨量本地推关键接口**：`/tools/clue/life/get/`（获取本地推线索列表，Scope 权限点：`本地推管理 100000005`）
- **Token 生命周期**：`auth_code` 10 分钟一次性有效；`Access_Token` 有效期 24 小时；`Refresh_Token` 有效期 30 天（刷新后旧的立即失效，务必持久化新的）。
- **敏感字段**：飞鱼/本地推部分敏感字段采用 **AES-256-GCM** 加密，需按官方文档解密。

### 2. 百度营销（基木鱼 / 营销通）
- 线索 API 联调指南：<https://yingxiao.baidu.com/new/mobile/help/details?id=17428&ly=help_next_m>
- 营销通线索 API 手册（PDF）：<https://bass-o-groove.cdn.bcebos.com/bass-o-groove/knowledge/4b534c47-7aa3-4184-5f54-161059846283/%E8%90%A5%E9%94%80%E9%80%9A%E7%BA%BF%E7%B4%A2API%E4%BA%A7%E5%93%81%E6%89%8B%E5%86%8Cv8.pdf>
- **oCPC 回传**：从落地页 URL 提取 `bd_vid` 参数，在 **1 小时内**回传给百度联调接口。

### 3. 腾讯广告（广点通 / Marketing API）
- 开发文档首页：<https://developers.e.qq.com/docs/start>
- 术语与技术准备（V3.0）：<https://developers.e.qq.com/v3.0/pages/terminology_introduction>
- 获取线索列表（`lead_clues/get`）：<https://developers.e.qq.com/docs/api/insights/leads/lead_clues_get>
- 获取表单线索（`leads/get`）：<https://developers.e.qq.com/docs/apilist/insights/leads>
- **鉴权方式**：`client_id`（AppID）+ `client_secret` + OAuth 2.0 获取 `access_token` / `refresh_token`。

### 4. 快手磁力引擎
- 开放平台首页：<https://developers.e.kuaishou.com/>
- 后链路线索管理：<https://developers.e.kuaishou.com/docs?docType=DSP&documentId=2572&menuId=3294>
- API 更新日志：<https://developers.e.kuaishou.com/tools/logs>

## 鉴权与联调说明
- 回调接口支持 `X-Webhook-Secret` 请求头或 `?secret=...` 查询参数校验。
- 各平台可单独设置 `callback_secret`；留空时沿用全局 `webhook_secret`。
- 收到线索后自动执行：**手机号规范化（+86/86 → 11 位）→ 去重 → 归属地识别 → 按规则自动分配 → 写入日志 → 群机器人通知**。
