<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace tests;

use app\middleware\SecurityFilter;
use PHPUnit\Framework\TestCase;
use support\Redis;
use support\Request;

/**
 * SecurityFilter 必须把请求头元数据传给 SecurityGuard：
 * webman 常驻进程里 $_SERVER 没有请求值，漏传会让 content_type 等检测器永远不触发
 */
final class SecurityFilterMetaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        try {
            Redis::ping();
        } catch (\Throwable $e) {
            self::markTestSkipped('Redis 不可用: ' . $e->getMessage());
        }
    }

    public function testUnsupportedContentTypeIsBlockedWith415(): void
    {
        $request = new Request(
            "POST /admin/user HTTP/1.1\r\nHost: example.com\r\nContent-Type: application/x-unsupported\r\nContent-Length: 2\r\n\r\n{}"
        );

        $response = (new SecurityFilter())->process($request, static fn () => response('ok'));

        self::assertSame(415, $response->getStatusCode());
    }

    public function testAllowedContentTypePassesThrough(): void
    {
        $request = new Request(
            "POST /admin/user HTTP/1.1\r\nHost: example.com\r\nContent-Type: application/json\r\nContent-Length: 2\r\n\r\n{}"
        );

        $response = (new SecurityFilter())->process($request, static fn () => response('ok'));

        self::assertSame('ok', $response->rawBody());
    }
}
