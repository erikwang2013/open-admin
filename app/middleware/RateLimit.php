<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\middleware;

use Webman\MiddlewareInterface;
use Webman\Http\Response;
use Webman\Http\Request;
use support\Redis;

class RateLimit implements MiddlewareInterface
{
    private int $defaultLimit = 60;
    private int $defaultWindow = 60;

    /**
     * 敏感路由独立限流（键必须与 config/route.php 中的完整路径一致，含 /api/v{n} 版本前缀）
     */
    private array $sensitive = [
        '/api/v1/auth/login'          => ['limit' => 10, 'window' => 60],
        '/api/v1/captcha/generate'    => ['limit' => 30, 'window' => 60],
        '/api/v1/captcha/verify'      => ['limit' => 30, 'window' => 60],
    ];

    /**
     * 解析路径对应的限流配置：命中敏感路由（含其子路径）用专属值，其余用默认值
     *
     * @return array{limit: int, window: int}
     */
    public function limitForPath(string $path): array
    {
        foreach ($this->sensitive as $pattern => $cfg) {
            if ($path === $pattern || str_starts_with($path, rtrim($pattern, '/') . '/')) {
                return $cfg;
            }
        }

        return ['limit' => $this->defaultLimit, 'window' => $this->defaultWindow];
    }

    public function process(Request $request, callable $handler): Response
    {
        $path = $request->path();
        $ip   = $request->getRealIp();

        ['limit' => $limit, 'window' => $window] = $this->limitForPath($path);

        $safePath = preg_replace('/[^a-zA-Z0-9_-]/', '_', $path);
        $key = "rate_limit:{$ip}:{$safePath}";
        $now = (int) (microtime(true) * 1000);
        $windowStart = $now - $window * 1000;

        // 原子化滑动窗口：Lua 脚本避免 TOCTOU 竞态
        $lua = <<<'LUA'
redis.call('ZREMRANGEBYSCORE', KEYS[1], 0, ARGV[1])
local count = redis.call('ZCARD', KEYS[1])
if count >= tonumber(ARGV[2]) then
    return {0, count}
end
redis.call('ZADD', KEYS[1], ARGV[3], ARGV[4])
redis.call('EXPIRE', KEYS[1], ARGV[5])
return {1, count + 1}
LUA;
        try {
            $result = Redis::eval($lua, [$key, $windowStart, $limit, $now, $now . '.' . mt_rand(), $window + 10], 1);
        } catch (\Throwable $e) {
            // API 与管理端限流失效必须失败关闭；健康检查/指标/非 API 路径放行，保证监控可用
            if (str_starts_with($path, '/api/') || str_starts_with($path, '/admin/')) {
                return json(['code' => 503, 'message' => '服务暂时不可用，请稍后再试', 'data' => []])->withStatus(503);
            }
            return $handler($request);
        }
        $count     = (int) ($result[1] ?? 0);
        $remaining = max($limit - $count, 0);
        $reset     = time() + $window;

        if (empty($result[0])) {
            return json([
                'code'    => 429,
                'message' => trans('rate_limited'),
                'data'    => [],
            ])->withStatus(429)->withHeaders([
                'X-RateLimit-Limit'     => (string) $limit,
                'X-RateLimit-Remaining' => '0',
                'X-RateLimit-Reset'     => (string) $reset,
                'Retry-After'           => (string) $window,
            ]);
        }

        $response = $handler($request);
        return $response->withHeaders([
            'X-RateLimit-Limit'     => (string) $limit,
            'X-RateLimit-Remaining' => (string) $remaining,
            'X-RateLimit-Reset'     => (string) $reset,
        ]);
    }
}
