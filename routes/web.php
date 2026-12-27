<?php
/**
 * 路由定义
 * 注意：静态路径需注册在带参数路径之前
 */

use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\ContractController;
use App\Controllers\CustomFieldController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\FollowUpController;
use App\Controllers\InstallController;
use App\Controllers\LogController;
use App\Controllers\PoolController;
use App\Controllers\ProductController;
use App\Controllers\ProfileController;
use App\Controllers\RecordingController;
use App\Controllers\ReminderController;
use App\Controllers\ReportController;
use App\Controllers\RoleController;
use App\Controllers\SettingController;
use App\Controllers\UserController;

/** @var \App\Support\Router $router */

// 安装向导
$router->get('/install', [InstallController::class, 'index']);
$router->post('/install', [InstallController::class, 'run']);

// 小程序 / 外部系统 JSON API（X-Api-Token 鉴权，不走 Cookie 登录态与 CSRF）
$router->post('/api/login', [ApiController::class, 'login']);
$router->post('/api/logout', [ApiController::class, 'logout']);
$router->get('/api/app/version', [ApiController::class, 'appVersion']);
$router->get('/api/dashboard', [ApiController::class, 'dashboard']);
$router->get('/api/customers', [ApiController::class, 'customers']);
$router->get('/api/users/assignable', [ApiController::class, 'assignableUsers']);
$router->get('/api/recordings', [ApiController::class, 'recordings']);
$router->post('/api/recordings', [ApiController::class, 'storeRecording']);
$router->get('/api/recordings/{id}', [ApiController::class, 'recordingDetail']);
$router->get('/api/recordings/{id}/audio', [ApiController::class, 'recordingAudio']);
$router->post('/api/recordings/{id}/transcript', [ApiController::class, 'recordingTranscript']);
$router->post('/api/customers/import', [ApiController::class, 'import']);
$router->get('/api/followups', [ApiController::class, 'followups']);
$router->get('/api/reminders', [ApiController::class, 'reminders']);
$router->get('/api/reports', [ApiController::class, 'reports']);
$router->get('/api/reports/calls', [ApiController::class, 'callReport']);
$router->post('/api/webhooks/leads/{channel}', [ApiController::class, 'webhookLeadByChannel']);
$router->post('/api/webhooks/leads', [ApiController::class, 'webhookLead']);
$router->get('/api/profile', [ApiController::class, 'profile']);
$router->post('/api/profile/password', [ApiController::class, 'changePassword']);
$router->get('/api/customers/{id}', [ApiController::class, 'customerDetail']);
$router->post('/api/customers/{id}/followups', [ApiController::class, 'addFollowUp']);
$router->post('/api/customers/{id}/status', [ApiController::class, 'changeStatus']);
$router->post('/api/customers/{id}/priority', [ApiController::class, 'changePriority']);
$router->post('/api/customers/{id}/claim', [ApiController::class, 'claim']);
$router->post('/api/customers/{id}/assign', [ApiController::class, 'assign']);
$router->post('/api/customers/{id}/recycle', [ApiController::class, 'recycle']);

// 认证
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/logout', [AuthController::class, 'logout']);
$router->post('/logout', [AuthController::class, 'logout']);

// 工作台
$router->get('/', [DashboardController::class, 'index']);

// 客资管理
$router->get('/customers', [CustomerController::class, 'index']);
$router->get('/customers/create', [CustomerController::class, 'create']);
$router->post('/customers', [CustomerController::class, 'store']);
$router->get('/customers/export', [CustomerController::class, 'export']);
$router->get('/customers/duplicates', [CustomerController::class, 'duplicates']);
$router->post('/customers/merge', [CustomerController::class, 'merge']);
$router->get('/customers/import', [CustomerController::class, 'showImport']);
$router->post('/customers/import', [CustomerController::class, 'import']);
$router->get('/customers/import-template', [CustomerController::class, 'importTemplate']);
$router->post('/customers/batch', [CustomerController::class, 'batch']);
$router->post('/customers/{id}/assign', [CustomerController::class, 'assign']);
$router->post('/customers/{id}/recycle', [CustomerController::class, 'recycle']);
$router->post('/customers/{id}/claim', [CustomerController::class, 'claim']);
$router->post('/customers/{id}/status', [CustomerController::class, 'status']);
$router->post('/customers/{id}/priority', [CustomerController::class, 'priority']);
$router->post('/customers/{id}/followups', [CustomerController::class, 'storeFollowUp']);
$router->post('/customers/{id}/delete', [CustomerController::class, 'destroy']);
$router->get('/customers/{id}/edit', [CustomerController::class, 'edit']);
$router->post('/customers/{id}', [CustomerController::class, 'update']);
$router->get('/customers/{id}', [CustomerController::class, 'show']);

// 公海池
$router->get('/pool', [PoolController::class, 'index']);
$router->post('/pool/claim-batch', [PoolController::class, 'claimBatch']);
$router->post('/pool/{id}/claim', [PoolController::class, 'claim']);

// 跟进记录
$router->get('/followups', [FollowUpController::class, 'index']);
$router->post('/followups/{id}/delete', [FollowUpController::class, 'destroy']);

// 通话录音
$router->get('/recordings', [RecordingController::class, 'index']);
$router->get('/recordings/{id}', [RecordingController::class, 'show']);
$router->get('/recordings/{id}/audio', [RecordingController::class, 'audio']);
$router->post('/recordings/{id}/analyze', [RecordingController::class, 'analyze']);
$router->post('/recordings/{id}/delete', [RecordingController::class, 'destroy']);

// 跟进提醒
$router->get('/reminders', [ReminderController::class, 'index']);

// 统计报表
$router->get('/reports', [ReportController::class, 'index']);
$router->get('/reports/export', [ReportController::class, 'export']);

// 员工管理
$router->get('/users', [UserController::class, 'index']);
$router->post('/users', [UserController::class, 'store']);
$router->post('/users/{id}/toggle', [UserController::class, 'toggle']);
$router->post('/users/{id}/reset-password', [UserController::class, 'resetPassword']);
$router->get('/users/{id}/edit', [UserController::class, 'edit']);
$router->post('/users/{id}', [UserController::class, 'update']);

// 角色权限
$router->get('/roles', [RoleController::class, 'index']);
$router->post('/roles', [RoleController::class, 'store']);
$router->post('/roles/{id}/delete', [RoleController::class, 'destroy']);
$router->post('/roles/{id}', [RoleController::class, 'update']);

// 系统参数与在线更新
$router->get('/settings', [SettingController::class, 'index']);
$router->post('/settings/ad-platforms', [SettingController::class, 'saveAdPlatforms']);
$router->post('/settings', [SettingController::class, 'save']);
$router->post('/settings/update/check', [SettingController::class, 'checkUpdate']);
$router->post('/settings/update/apply', [SettingController::class, 'applyUpdate']);
$router->post('/settings/clear-demo', [SettingController::class, 'clearDemo']);
$router->post('/settings/app-release', [SettingController::class, 'saveAppRelease']);
$router->post('/settings/app-release/sync-github', [SettingController::class, 'syncAppFromGithub']);

// 自定义字段（全行业通用）
$router->get('/custom-fields', [CustomFieldController::class, 'index']);
$router->get('/custom-fields/create', [CustomFieldController::class, 'create']);
$router->post('/custom-fields/preset', [CustomFieldController::class, 'applyPreset']);
$router->post('/custom-fields', [CustomFieldController::class, 'store']);
$router->get('/custom-fields/{id}/edit', [CustomFieldController::class, 'edit']);
$router->post('/custom-fields/{id}/toggle', [CustomFieldController::class, 'toggle']);
$router->post('/custom-fields/{id}/delete', [CustomFieldController::class, 'destroy']);
$router->post('/custom-fields/{id}', [CustomFieldController::class, 'update']);

// 操作日志
$router->get('/logs/logins', [LogController::class, 'logins']);
$router->get('/logs', [LogController::class, 'index']);

// 个人中心
$router->get('/profile', [ProfileController::class, 'index']);
$router->post('/profile', [ProfileController::class, 'update']);
$router->post('/profile/password', [ProfileController::class, 'password']);

// 产品管理
$router->get('/products', [ProductController::class, 'index']);
$router->get('/products/create', [ProductController::class, 'create']);
$router->post('/products', [ProductController::class, 'store']);
$router->get('/products/{id}/edit', [ProductController::class, 'edit']);
$router->post('/products/{id}/delete', [ProductController::class, 'destroy']);
$router->post('/products/{id}', [ProductController::class, 'update']);

// 合同管理
$router->get('/contracts', [ContractController::class, 'index']);
$router->get('/contracts/create', [ContractController::class, 'create']);
$router->post('/contracts', [ContractController::class, 'store']);
$router->get('/contracts/{id}/edit', [ContractController::class, 'edit']);
$router->post('/contracts/{id}/payment', [ContractController::class, 'recordPayment']);
$router->post('/contracts/{id}/delete', [ContractController::class, 'destroy']);
$router->post('/contracts/{id}', [ContractController::class, 'update']);
$router->get('/contracts/{id}', [ContractController::class, 'show']);
