<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use app\model\OperationLog;
use support\Request;
use support\Response;

/**
 * @Apidoc\Title("操作日志")
 */
class LogController extends BaseController
{
    /**
     * @Apidoc\Title("操作日志")
     * @Apidoc\Group("操作日志")
     * @Apidoc\Url("/admin/log")
     * @Apidoc\Desc("分页获取操作日志，支持多条件筛选")
     * @Apidoc\Param("page", type="int", require=false, desc="页码", default="1")
     * @Apidoc\Param("limit", type="int", require=false, desc="每页条数", default="15")
     * @Apidoc\Param("user_id", type="string", require=false, desc="用户ID")
     * @Apidoc\Param("action", type="string", require=false, desc="操作动作")
     * @Apidoc\Param("path", type="string", require=false, desc="请求路径")
     * @Apidoc\Param("start_date", type="string", require=false, desc="开始日期")
     * @Apidoc\Param("end_date", type="string", require=false, desc="结束日期")
     * @Apidoc\Returned("list", type="array", desc="日志列表")
     * @Apidoc\Returned("total", type="int", desc="总数")
     */
    public function index(Request $request): Response
    {
        [$page, $limit] = self::clampPage((int) $request->input('page', 1), (int) $request->input('limit', 15));
        $userId    = $request->input('user_id');
        $action    = $request->input('action');
        $path      = $request->input('path');
        $startDate = $request->input('start_date');
        $endDate   = $request->input('end_date');

        $userId    = is_scalar($userId) && $userId !== '' ? (string) $userId : null;
        $action    = is_string($action) && $action !== '' ? $action : null;
        $path      = is_string($path) && $path !== '' ? $path : null;
        $dateRegex = '/^\d{4}-\d{2}-\d{2}$/';
        $startDate = is_string($startDate) && preg_match($dateRegex, $startDate) ? $startDate : null;
        $endDate   = is_string($endDate) && preg_match($dateRegex, $endDate) ? $endDate : null;

        $query = OperationLog::with('user');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }
        if ($action !== null) {
            $query->where('action', $action);
        }
        if ($path !== null) {
            $query->where('path', 'like', "%{$path}%");
        }
        // 区间比较代替 whereDate，created_at 索引可用
        if ($startDate !== null) {
            $query->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        if ($endDate !== null) {
            $query->where('created_at', '<', date('Y-m-d 00:00:00', strtotime($endDate . ' +1 day')));
        }

        $total = $query->count();
        $list  = $query->offset(($page - 1) * $limit)
                       ->limit($limit)
                       ->orderBy('id', 'desc')
                       ->get()
                       ->map(function ($log) {
                           $data = $log->toArray();
                           $data['id']        = $this->encodeId($data['id']);
                           $data['user_name'] = $log->user->username ?? '系统';
                           unset($data['user'], $data['user_id']);
                           return $data;
                       });

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
        ]);
    }
}
