<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

use Webman\Route;
use support\Request;

/**
 * API 路由配置
 *
 * 路由分组说明:
 * - /admin/*   管理端接口，需要 JWT 认证 + 权限校验
 * - /api/v{version}/*  客户端接口，版本号体现在路由前缀中（如 /api/v1/auth/login）
 * - /health     健康检查（无需认证）
 *
 * API 版本策略:
 * - 版本号以 URL 前缀形式存在（/api/v1/...、/api/v2/...），不使用请求头
 * - 新增版本: 创建 app/api/{version}/controller/ 目录并在下方注册对应版本路由组
 */

// ============================================================
// 站点首页（无需认证）— 项目介绍、项目宠物与入口导航
// ============================================================
Route::get('/', function () {
    return view('index/view');
});

// ============================================================
// 系统安装向导（无需认证，无中间件依赖）
// 已安装（存在 runtime/install.lock）时不再注册：避免公网可达的安装入口改写 .env / 创建管理员
// ============================================================
if (!is_file(runtime_path('install.lock'))) {
    Route::get('/install', [app\admin\controller\InstallController::class, 'index']);
    Route::post('/install/step2', [app\admin\controller\InstallController::class, 'step2']);
    Route::post('/install/install', [app\admin\controller\InstallController::class, 'install']);
}

// ============================================================
// 健康检查（全局，无需认证）
// ============================================================
Route::get('/health', [app\admin\controller\HealthController::class, 'index']);

// Prometheus 指标（无需认证）
Route::get('/metrics', [app\admin\controller\MetricsController::class, 'index']);

// security.txt — RFC 9116 安全漏洞报告联系人
Route::get('/.well-known/security.txt', function () {
    return response(<<<'TXT'
Contact: mailto:erik@erik.xyz
Expires: 2027-12-31T23:59:59Z
Preferred-Languages: zh, en
Canonical: https://erik.xyz/.well-known/security.txt
TXT
    , 200, ['Content-Type' => 'text/plain; charset=utf-8']);
});

// API 文档（全局，无需认证）
Route::get('/api/docs', [app\admin\controller\DocsController::class, 'index']);

// 角色选项 — 用户表单下拉/多选使用（无需权限校验，只需认证）
// 必须在 /admin 组之前注册，避免被 /admin/role/{id} 抢先匹配
Route::get('/admin/role/options', [app\admin\controller\RoleController::class, 'options'])
    ->middleware([app\middleware\AdminAuth::class]);

// 导入任务状态 — 轮询接口，只需认证（控制器内校验任务归属）
// 必须在 /admin 组之前注册，避免被权限校验拦截
Route::get('/admin/import/status/{job}', [app\admin\controller\ImportController::class, 'status'])
    ->middleware([app\middleware\AdminAuth::class]);

// ============================================================
// 管理端路由
// ============================================================
Route::group('/admin', function () {
    // 仪表盘
    Route::get('/dashboard', [app\admin\controller\DashboardController::class, 'index']);

    // 用户管理
    Route::resource('/user', app\admin\controller\UserController::class);
    Route::post('/user/batch/destroy', [app\admin\controller\UserController::class, 'batchDestroy']);
    Route::post('/user/batch/status', [app\admin\controller\UserController::class, 'batchStatus']);

    // 角色管理
    Route::resource('/role', app\admin\controller\RoleController::class);

    // 权限管理
    Route::resource('/permission', app\admin\controller\PermissionController::class);

    // 系统配置
    Route::get('/config', [app\admin\controller\ConfigController::class, 'index']);
    Route::post('/config', [app\admin\controller\ConfigController::class, 'store']);
    Route::put('/config/{id}', [app\admin\controller\ConfigController::class, 'update']);
    Route::delete('/config/{id}', [app\admin\controller\ConfigController::class, 'destroy']);

    // 操作日志
    Route::get('/log', [app\admin\controller\LogController::class, 'index']);

    // 个人中心
    Route::put('/profile', [app\admin\controller\ProfileController::class, 'updateProfile']);
    Route::put('/profile/password', [app\admin\controller\ProfileController::class, 'updatePassword']);
    Route::post('/profile/logout', [app\admin\controller\ProfileController::class, 'logout']);

    // 导出
    Route::post('/export/excel', [app\admin\controller\ExportController::class, 'excel']);
    Route::post('/export/pdf', [app\admin\controller\ExportController::class, 'pdf']);

    // 导入
    Route::post('/import/users', [app\admin\controller\ImportController::class, 'users']);

    // 文件上传
    Route::post('/upload', [app\admin\controller\UploadController::class, 'upload']);
})->middleware([
    app\middleware\AdminAuth::class,
    app\middleware\AdminPermission::class,
    app\middleware\OperationLog::class,
]);

// 个人中心 — 查看个人信息（无需权限校验，只需认证）
Route::get('/admin/profile', [app\admin\controller\ProfileController::class, 'show'])
    ->middleware([app\middleware\AdminAuth::class]);

// ============================================================
// 公开接口 v1（版本体现在 URL 前缀 /api/v1，不使用请求头）
// 新增版本: 创建 app/api/v{version}/controller/ 目录并注册对应路由组
// ============================================================
Route::group('/api/v1', function () {
    // 点击验证码
    Route::post('/captcha/generate', [app\api\v1\controller\CaptchaController::class, 'generate']);
    Route::post('/captcha/verify', [app\api\v1\controller\CaptchaController::class, 'verify']);

    // 认证
    Route::post('/auth/login', [app\api\v1\controller\AuthController::class, 'login']);
    Route::post('/auth/refresh', [app\api\v1\controller\AuthController::class, 'refresh']);
    // 传输加密公钥（无认证，公钥可安全公开）
    Route::get('/auth/public-key', [app\api\v1\controller\AuthController::class, 'publicKey']);
});

// CORS 预检兜底 — OPTIONS 不匹配已注册路由，fallback 不走中间件链，
// 故在此直接注入 CORS 响应头
Route::fallback(function (\support\Request $request) {
    if ($request->method() === 'OPTIONS') {
        return response('', 204, [
            'Access-Control-Allow-Origin'      => '*',
            'Access-Control-Allow-Methods'     => 'GET,POST,PUT,DELETE,OPTIONS',
            'Access-Control-Allow-Headers'     => 'Authorization,Content-Type,Accept-Language',
            'Access-Control-Max-Age'           => '86400',
        ]);
    }
    return response('<h1>404 Not Found</h1>', 404);
});

// 关闭默认路由
Route::disableDefaultRoute();
