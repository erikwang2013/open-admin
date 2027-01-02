<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\common;

use Erikwang2013\Security\Storage\StorageInterface;
use support\Redis;

/**
 * 安全包存储实现 — 委托给 support\Redis 单例（自动读取 REDIS_HOST/PORT/PASSWORD/DB 与 REDIS_PREFIX）
 *
 * 包自带 type=redis 只认外部注入的 redis_instance，未注入时会 new 一个未连接的 \Redis
 * 并默认连 127.0.0.1，在容器部署中连接失败会导致每个请求 500。
 */
class SecurityRedisStorage implements StorageInterface
{
    private string $prefix;

    public function __construct(string $prefix = 'security:')
    {
        $this->prefix = $prefix;
    }

    public function get(string $key): mixed
    {
        $value = Redis::get($this->prefix . $key);
        if ($value === false || $value === null) {
            return null;
        }
        $decoded = json_decode((string) $value, true);
        return $decoded !== null || $value === 'null' ? $decoded : $value;
    }

    public function set(string $key, mixed $value): void
    {
        $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        Redis::set($this->prefix . $key, $encoded !== false ? $encoded : (string) $value);
    }

    public function delete(string $key): void
    {
        Redis::del($this->prefix . $key);
    }

    public function has(string $key): bool
    {
        return (int) Redis::exists($this->prefix . $key) > 0;
    }

    public function all(): array
    {
        $result = [];
        foreach ((array) Redis::keys($this->prefix . '*') as $fullKey) {
            $fullKey = (string) $fullKey;
            $pos = strpos($fullKey, $this->prefix);
            $key = $pos === false ? $fullKey : substr($fullKey, $pos + strlen($this->prefix));
            $result[$key] = $this->get($key);
        }
        return $result;
    }

    public function clear(): void
    {
        foreach ((array) Redis::keys($this->prefix . '*') as $fullKey) {
            Redis::del((string) $fullKey);
        }
    }
}
