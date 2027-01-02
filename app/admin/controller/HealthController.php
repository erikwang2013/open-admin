<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use support\Request;
use support\Response;
use support\Db;
use support\Redis;
use Throwable;

/**
 * @Apidoc\Title("健康检查")
 */
class HealthController
{
    /**
     * @Apidoc\Title("健康检查")
     * @Apidoc\Group("运维管理")
     * @Apidoc\Url("/health")
     * @Apidoc\Desc("系统健康检查，返回各组件状态")
     * @Apidoc\Returned("app", type="string", desc="应用名称")
     * @Apidoc\Returned("version", type="string", desc="版本号")
     * @Apidoc\Returned("php", type="string", desc="PHP版本")
     * @Apidoc\Returned("database", type="string", desc="数据库状态")
     * @Apidoc\Returned("redis", type="string", desc="Redis状态")
     * @Apidoc\Returned("timestamp", type="int", desc="服务器时间戳")
     */
    public function index(Request $request): Response
    {
        $database = $this->checkDb();
        $redis = $this->checkRedis();
        $healthy = $database === 'ok' && $redis === 'ok';

        // 依赖不可用时返回 503，Docker healthcheck / 负载均衡才能感知故障
        return json([
            'code' => $healthy ? 0 : 503,
            'message' => $healthy ? 'success' : 'degraded',
            'data' => [
                'app'           => 'open-admin',
                'version'       => (string) config('app.version', '1.0'),
                'php'           => PHP_VERSION,
                'database'      => $database,
                'redis'         => $redis,
                'timestamp'     => time(),
            ],
        ])->withStatus($healthy ? 200 : 503);
    }

    private function checkDb(): string
    {
        try {
            Db::select('SELECT 1');
            return 'ok';
        } catch (Throwable) {
            return 'unavailable';
        }
    }

    private function checkRedis(): string
    {
        try {
            Redis::ping();
            return 'ok';
        } catch (Throwable) {
            return 'unavailable';
        }
    }
}
