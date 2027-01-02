<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use app\model\AdminUser;
use app\common\EncryptionService;
use app\model\OperationLog;
use support\Redis;
use support\Request;
use support\Response;

/**
 * @Apidoc\Title("仪表盘")
 */
class DashboardController extends BaseController
{
    /**
     * @Apidoc\Title("仪表盘数据")
     * @Apidoc\Group("仪表盘")
     * @Apidoc\Url("/admin/dashboard")
     * @Apidoc\Desc("聚合统计/趋势/分布/最近操作，Redis缓存5分钟")
     * @Apidoc\Returned("stats", type="array", desc="统计卡片数据")
     * @Apidoc\Returned("trends", type="array", desc="趋势图数据")
     * @Apidoc\Returned("distribution", type="array", desc="分布数据")
     * @Apidoc\Returned("recent_logs", type="array", desc="最近操作日志")
     */
    public function index(Request $request): Response
    {
        // Redis 缓存 5 分钟，避免每次请求跑 5+ 条 SQL
        $cacheKey = 'dashboard:data';
        try {
            $cached = Redis::get($cacheKey);
            if ($cached) {
                return $this->success(json_decode($cached, true));
            }
        } catch (\Throwable $e) {
            // Redis 不可用时跳过缓存，直接查询
        }

        $today = date('Y-m-d');
        $startOfRange = date('Y-m-d', strtotime('-29 days'));

        $data = [
            'stats' => $this->getStats($today),
            'trends' => $this->getTrends($startOfRange),
            'distribution' => $this->getDistribution(),
            'recent_logs' => $this->getRecentLogs(),
        ];

        try {
            Redis::setex($cacheKey, 300, json_encode($data, JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            // 缓存写入失败不影响响应
        }

        return $this->success($data);
    }

    /**
     * 某天的闭开区间 [当天 00:00:00, 次日 00:00:00)，区间比较可以走时间列索引
     * （whereDate 会把列包进 DATE() 函数导致全表扫描）
     *
     * @return array{0: string, 1: string}
     */
    private static function dayBounds(string $date): array
    {
        $start = strtotime($date);
        return [date('Y-m-d 00:00:00', $start), date('Y-m-d 00:00:00', strtotime('+1 day', $start))];
    }

    private function getStats(string $today): array
    {
        [$dayStart, $dayEnd] = self::dayBounds($today);
        $totalUsers = AdminUser::count();
        $todayNew = AdminUser::where('created_at', '>=', $dayStart)->where('created_at', '<', $dayEnd)->count();
        $todayActive = AdminUser::where('last_login_at', '>=', $dayStart)->where('last_login_at', '<', $dayEnd)->count();
        $todayLogs = OperationLog::where('created_at', '>=', $dayStart)->where('created_at', '<', $dayEnd)->count();

        return [
            [
                'label' => '用户总数',
                'value' => (string) $totalUsers,
                'icon' => 'people',
                'color' => '#1677FF',
                'trend' => $this->calcTrend(AdminUser::class),
            ],
            [
                'label' => '今日新增',
                'value' => (string) $todayNew,
                'icon' => 'person_add',
                'color' => '#52C41A',
            ],
            [
                'label' => '活跃用户',
                'value' => (string) $todayActive,
                'icon' => 'bolt',
                'color' => '#FA8C16',
            ],
            [
                'label' => '操作日志',
                'value' => (string) $todayLogs,
                'icon' => 'description',
                'color' => '#722ED1',
            ],
        ];
    }

    private function getTrends(string $startOfRange): array
    {
        $dates = [];
        $userGrowth = [];
        $logCounts = [];

        // 生成日期序列
        for ($i = 29; $i >= 0; $i--) {
            $dates[] = date('Y-m-d', strtotime("+{$i} days", strtotime($startOfRange)));
        }

        $rangeStart = $startOfRange . ' 00:00:00';

        // 一次查询获取用户每日新增数，PHP 内累加
        $dailyNewUsers = AdminUser::where('created_at', '>=', $rangeStart)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->pluck('count', 'date')
            ->toArray();

        $cumulative = AdminUser::where('created_at', '<', $rangeStart)->count();
        foreach ($dates as $date) {
            $cumulative += $dailyNewUsers[$date] ?? 0;
            $userGrowth[] = $cumulative;
        }

        // 一次查询获取操作日志每日数量
        $dailyLogs = OperationLog::where('created_at', '>=', $rangeStart)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->pluck('count', 'date')
            ->toArray();

        foreach ($dates as $date) {
            $logCounts[] = $dailyLogs[$date] ?? 0;
        }

        return [
            'dates' => $dates,
            'series' => [
                ['name' => '累计用户', 'data' => $userGrowth, 'color' => '#1677FF'],
                ['name' => '操作日志', 'data' => $logCounts, 'color' => '#52C41A'],
            ],
        ];
    }

    private function getDistribution(): array
    {
        return [
            'user_status' => [
                ['name' => '启用', 'value' => AdminUser::where('status', 1)->count()],
                ['name' => '禁用', 'value' => AdminUser::where('status', 0)->count()],
            ],
        ];
    }

    private function getRecentLogs(): array
    {
        return OperationLog::with('user')
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($log) {
                $data = $log->toArray();
                $data['id'] = $this->encodeId($data['id']);
                $data['user_name'] = $log->user->username ?? '系统';
                unset($data['user'], $data['user_id']);
                return $data;
            })
            ->toArray();
    }

    private function calcTrend(string $modelClass): ?float
    {
        [$todayStart, $todayEnd] = self::dayBounds(date('Y-m-d'));
        [$yesterdayStart, $yesterdayEnd] = self::dayBounds(date('Y-m-d', strtotime('-1 day')));
        $today = $modelClass::where('created_at', '>=', $todayStart)->where('created_at', '<', $todayEnd)->count();
        $yesterday = $modelClass::where('created_at', '>=', $yesterdayStart)->where('created_at', '<', $yesterdayEnd)->count();

        if ($yesterday === 0) {
            return $today > 0 ? 100.0 : 0.0;
        }
        return round(($today - $yesterday) / $yesterday * 100, 1);
    }
}
