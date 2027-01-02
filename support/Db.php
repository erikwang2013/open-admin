<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace support;

use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;

/**
 * 数据库入口 — 基于 illuminate/database Capsule 的统一封装
 *
 * 不依赖 webman/database 插件（该插件 2.x 要求 webman-framework 2.x / PHP 8.1+），
 * 从而兼容 PHP 8.0–8.6 与 Laravel 9–11：读取 config('database') 注册连接、
 * 设为全局、启动 Eloquent。常驻 worker 每进程一条连接，断线由 illuminate 自动重连。
 */
class Db
{
    private static ?Capsule $capsule = null;

    public static function init(): Capsule
    {
        if (self::$capsule !== null) {
            return self::$capsule;
        }

        $config = config('database', []);
        $connections = $config['connections'] ?? [];
        $default = $config['default'] ?? null;

        $capsule = new Capsule(IlluminateContainer::getInstance());
        if (is_string($default) && isset($connections[$default])) {
            $capsule->addConnection($connections[$default], $default);
            $capsule->getDatabaseManager()->setDefaultConnection($default);
        }
        foreach ($connections as $name => $connection) {
            if ($name !== $default) {
                $capsule->addConnection($connection, $name);
            }
        }
        if (class_exists(Dispatcher::class)) {
            $capsule->setEventDispatcher(new Dispatcher(IlluminateContainer::getInstance()));
        }
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        return self::$capsule = $capsule;
    }

    public static function getInstance(): ?Capsule
    {
        return self::$capsule;
    }

    /**
     * @return \Illuminate\Database\Connection[]
     */
    public static function getConnections(): array
    {
        return self::init()->getDatabaseManager()->getConnections();
    }

    public static function __callStatic(string $name, array $arguments): mixed
    {
        $capsule = self::init();
        if ($name === 'connection') {
            return $capsule->getConnection($arguments[0] ?? null);
        }
        if ($name === 'table') {
            return $capsule->getConnection($arguments[2] ?? null)->table($arguments[0], $arguments[1] ?? null);
        }
        if ($name === 'schema') {
            return $capsule->getConnection($arguments[0] ?? null)->getSchemaBuilder();
        }
        // select/selectOne/statement/transaction 等直接转发到默认连接
        return $capsule->getConnection()->{$name}(...$arguments);
    }
}
