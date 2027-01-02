<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use app\common\HashidsService;
use app\common\SnowflakeService;
use app\common\EncryptionService;
use app\model\AdminUser;
use support\Redis;
use support\Request;
use support\Response;

/**
 * 管理端基础控制器
 * 提供统一响应格式、ID编解码、snowflake ID 生成
 */
class BaseController
{
    protected const PASSWORD_CONFIRM_THROTTLED = '密码验证失败次数过多，请 5 分钟后再试';

    /**
     * 成功响应
     */
    protected function success($data = [], string $message = 'success', int $code = 0): Response
    {
        return json(['code' => $code, 'message' => $message, 'data' => $data]);
    }

    /**
     * 失败响应
     */
    protected function fail(string $message = 'fail', int $code = 500, $data = []): Response
    {
        return json(['code' => $code, 'message' => $message, 'data' => $data]);
    }

    /**
     * 将模型 ID 编码为 hashid 字符串
     */
    protected function encodeId(int $id): string
    {
        return HashidsService::encode($id);
    }

    /**
     * 将 hashid 字符串解码为原始 ID
     */
    protected function decodeId(string $hashid): int
    {
        return HashidsService::decode($hashid);
    }

    /**
     * 解码 hashid；无效 ID 返回 422 响应而不是抛异常导致 500
     */
    protected function decodeIdOrFail(string $hashid): int|Response
    {
        try {
            return $this->decodeId($hashid);
        } catch (\InvalidArgumentException) {
            return $this->fail('无效的ID', 422);
        }
    }

    /**
     * 批量编码数组中的 ID 字段
     */
    protected function encodeIds(array $data, array $idFields = ['id']): array
    {
        return HashidsService::encodeIds($data, $idFields);
    }

    /**
     * 生成新的 snowflake ID
     */
    protected function generateId(): int
    {
        return SnowflakeService::generate();
    }

    /**
     * 校正分页参数 — 页码至少为 1，每页条数限制在 1~100
     */
    protected static function clampPage(int $page, int $limit): array
    {
        return [max(1, $page), $limit < 1 ? 15 : min($limit, 100)];
    }

    /**
     * 二次确认 — 验证当前登录用户密码
     * 敏感操作（删除、导出等）调用此方法确认身份
     *
     * @param int $adminId 当前登录用户 ID
     * @param mixed $password 用户输入的密码（非字符串一律视为空）
     * @return string|null 错误消息，null 表示验证通过
     */
    protected function confirmPassword(int $adminId, mixed $password, Request $request): ?string
    {
        if (!is_string($password) || $password === '') {
            return trans('password_confirm_required');
        }

        if (!$this->consumePasswordConfirmAttempt($adminId)) {
            return self::PASSWORD_CONFIRM_THROTTLED;
        }

        $decrypted = EncryptionService::decryptTransmission($password);
        $admin = AdminUser::find($adminId);
        if (!$admin || !password_verify($decrypted, $admin->password)) {
            return trans('password_confirm_failed');
        }

        $this->clearPasswordConfirmThrottle($adminId);

        return null; // 验证通过
    }

    /**
     * 密码校验失败计数（5 次 / 300 秒），返回 false 表示超出窗口上限
     * 删除/改密等密码验证入口统一走这里，Redis 故障时不阻断本次校验
     */
    protected function consumePasswordConfirmAttempt(int $adminId): bool
    {
        $throttleKey = "pwd_confirm_fail:{$adminId}";
        try {
            // 先原子自增再判断，避免并发请求在 GET 与 INCR 之间同时通过
            $attempts = (int) Redis::eval(
                "local n = redis.call('incr', KEYS[1]) if n == 1 then redis.call('expire', KEYS[1], 300) end return n",
                [$throttleKey],
                1
            );
            return $attempts <= 5;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * 密码校验成功后清零失败计数
     */
    protected function clearPasswordConfirmThrottle(int $adminId): void
    {
        try { Redis::del("pwd_confirm_fail:{$adminId}"); } catch (\Throwable) {}
    }

    /**
     * 会话吊销失败（Redis 不可用）时的 503 响应
     * 调用方必须在写库前中止，避免数据库已变更但旧会话仍然有效
     */
    protected function sessionRevokeFailure(): Response
    {
        return $this->fail('会话吊销失败，请稍后重试', 503)->withStatus(503);
    }
}
