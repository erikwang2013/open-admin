<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace tests;

use app\admin\controller\InstallController;
use PHPUnit\Framework\TestCase;

final class InstallEnvTest extends TestCase
{
    public function testReplaceEnvValueWritesLiteralValue(): void
    {
        $env = "DB_HOST=old\nDB_PASSWORD=old\n";
        $out = InstallController::replaceEnvValue($env, 'DB_PASSWORD', 'p$1\\ss#{word}');

        self::assertStringContainsString('DB_PASSWORD=p$1\\ss#{word}', $out);
        self::assertStringContainsString('DB_HOST=old', $out);
    }

    public function testReplaceEnvValueAppendsMissingKey(): void
    {
        $out = InstallController::replaceEnvValue('APP_DEBUG=false', 'DB_HOST', '127.0.0.1');

        self::assertSame("APP_DEBUG=false\nDB_HOST=127.0.0.1", $out);
    }

    public function testReplaceEnvValueStripsNewlinesToPreventEnvInjection(): void
    {
        $out = InstallController::replaceEnvValue("DB_HOST=old\n", 'DB_HOST', "evil\nJWT_SECRET_KEY=x");

        self::assertStringNotContainsString("\nJWT_SECRET_KEY", $out);
        self::assertStringContainsString('DB_HOST=evilJWT_SECRET_KEY=x', $out);
    }
}
