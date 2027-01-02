<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\middleware;

use app\model\AdminUser;
use support\Redis;
use support\Request;
use Webman\Http\Response;

class AdminPermission
{
    private const CACHE_TTL = 60; // 权限缓存 60 秒

    public function process(Request $request, callable $next): Response
    {
        $adminId = $request->adminId ?? 0;
        if (!$adminId) {
            return $next($request);
        }

        $path = $request->path();
        $method = $request->method();

        // 使用路由模式路径（如 /admin/role/{id}），去除动态参数后构建权限键
        $routePath = $request->route ? $request->route->getPath() : $path;
        $routePath = preg_replace('/\{[^}]+\}/', '', $routePath);
        $routePath = trim(preg_replace('#/+#', '/', $routePath), '/');

        $permissions = $this->getUserPermissions($adminId);

        if (in_array('*', $permissions)) {
            return $next($request);
        }

        $requiredPermission = strtolower($method) . '.' . $routePath;

        if (!in_array($requiredPermission, $permissions)) {
            return json(['code' => 403, 'message' => '无权限访问', 'data' => []])->withStatus(403);
        }

        return $next($request);
    }

    private function getUserPermissions(int $adminId): array
    {
        // Redis 缓存，避免每请求 N+1 查询；版本号递增即整体失效，旧键 60 秒后自然过期
        $version = 0;
        try {
            $version = (int) Redis::get('perm_version');
        } catch (\Throwable) {}

        $cacheKey = "perm:{$version}:{$adminId}";
        try {
            $cached = Redis::get($cacheKey);
            if ($cached) {
                return json_decode($cached, true);
            }
        } catch (\Throwable) {}

        $user = AdminUser::find($adminId);
        if (!$user) return [];

        $permissions = [];
        foreach ($user->roles as $role) {
            if ($role->status === 0) continue;
            // 超级管理员不受权限行约束，直接放行全部权限（命中下方 '*' 分支）
            if ($role->slug === 'super_admin') {
                $permissions = ['*'];
                break;
            }
            foreach ($role->permissions as $perm) {
                // 通配只允许来自 super_admin 角色（上方已处理），普通权限行里的 '*' 一律忽略
                if ($perm->slug === '*') {
                    continue;
                }
                $permissions[] = $perm->slug;
            }
        }
        $permissions = array_unique($permissions);

        try {
            Redis::setex($cacheKey, self::CACHE_TTL, json_encode($permissions));
        } catch (\Throwable) {}

        return $permissions;
    }
}
