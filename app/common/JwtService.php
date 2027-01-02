<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\common;

use Erikwang2013\Jwt\JWT;
use Erikwang2013\Jwt\JWTFactory;

/**
 * JWT 实例统一入口 — 配置读取与实例复用集中在此
 */
class JwtService
{
    private static ?JWT $jwt = null;

    public static function get(): JWT
    {
        if (self::$jwt === null) {
            self::$jwt = JWTFactory::createFromConfig(config('plugin.erikwang2013.jwt.jwt', []));
        }
        return self::$jwt;
    }
}
