<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace tests;

use app\middleware\OperationLog;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class OperationLogFilterTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function filter(array $input): array
    {
        // PHP 8.0 需要 setAccessible()；8.1+ 无需设置且新版本已废弃
        $method = new ReflectionMethod(OperationLog::class, 'filterSensitive');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return $method->invoke(new OperationLog(), $input);
    }

    public function testMasksSensitiveFields(): void
    {
        self::assertSame(
            [
                'password' => '***',
                'phone'    => '***',
                'email'    => '***',
                'id_card'  => '***',
            ],
            self::filter([
                'password' => 'secret-password',
                'phone'    => '13812345678',
                'email'    => 'alice@example.com',
                'id_card'  => '110101199001011234',
            ])
        );
    }

    public function testRecursesIntoNestedArrays(): void
    {
        $input = [
            'user' => [
                'name'     => 'Alice',
                'password' => 'secret-password',
                'profile'  => [
                    'phone'   => '13812345678',
                    'email'   => 'alice@example.com',
                    'id_card' => '110101199001011234',
                ],
            ],
            'items' => [
                ['password' => 'one'],
                ['password' => 'two'],
            ],
        ];

        self::assertSame(
            [
                'user' => [
                    'name'     => 'Alice',
                    'password' => '***',
                    'profile'  => [
                        'phone'   => '***',
                        'email'   => '***',
                        'id_card' => '***',
                    ],
                ],
                'items' => [
                    ['password' => '***'],
                    ['password' => '***'],
                ],
            ],
            self::filter($input)
        );
    }

    public function testLeavesUnrelatedValuesUntouched(): void
    {
        $input = [
            'username'  => 'alice',
            'real_name' => '<b>Alice</b>',
            'status'    => 1,
            'tags'      => ['admin', 'staff'],
            'nested'    => ['count' => 2, 'enabled' => true],
        ];

        self::assertSame($input, self::filter($input));
    }

    public function testTruncateInputKeepsJsonWithinTextColumnLimit(): void
    {
        $long = str_repeat('中', 40000); // 120000 字节，超过 TEXT 列上限
        $result = OperationLog::truncateInput($long);

        self::assertLessThanOrEqual(60000, strlen($result));
        self::assertStringEndsWith('...[truncated]', $result);
        self::assertTrue(mb_check_encoding($result, 'UTF-8'));

        $short = '{"ok":1}';
        self::assertSame($short, OperationLog::truncateInput($short));
    }
}
