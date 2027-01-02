<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\admin\controller;

use app\common\RbacService;
use app\model\AdminPermission;
use app\model\AdminRole;
use InvalidArgumentException;
use support\Request;
use support\Response;
use app\common\Validator;

/**
 * @Apidoc\Title("角色管理")
 */
class RoleController extends BaseController
{
    /**
     * @Apidoc\Title("角色列表")
     * @Apidoc\Group("角色管理")
     * @Apidoc\Url("/admin/role")
     * @Apidoc\Desc("分页获取角色列表")
     * @Apidoc\Param("page", type="int", require=false, desc="页码", default="1")
     * @Apidoc\Param("limit", type="int", require=false, desc="每页条数", default="15")
     * @Apidoc\Returned("list", type="array", desc="角色列表")
     * @Apidoc\Returned("total", type="int", desc="总数")
     */
    public function index(Request $request): Response
    {
        [$page, $limit] = self::clampPage((int) $request->input('page', 1), (int) $request->input('limit', 15));
        $keyword = $request->input('keyword', '');
        $keyword = is_string($keyword) ? trim($keyword) : '';
        $status = $request->input('status');

        $query = AdminRole::withCount('users')->with('permissions');

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('slug', 'like', "%{$keyword}%");
            });
        }
        if ($status !== null && $status !== '' && is_scalar($status)) {
            $query->where('status', (int) $status);
        }

        $total = $query->count();
        $list = $query->offset(($page - 1) * $limit)
                      ->limit($limit)
                      ->orderBy('id', 'asc')
                      ->get()
                      ->map(function ($role) {
                          $data = $this->encodeIds($role->toArray());
                          // 编辑弹框靠该字段回显已选权限；缺失会把角色权限清空
                          unset($data['permissions']);
                          $data['permissions'] = $role->permissions
                              ->map(fn ($perm) => [
                                  'id'   => $this->encodeId((int) $perm->id),
                                  'name' => $perm->name,
                                  'slug' => $perm->slug,
                              ])
                              ->values()
                              ->all();
                          return $data;
                      });

        return $this->success([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    /**
     * @Apidoc\Title("角色选项")
     * @Apidoc\Group("角色管理")
     * @Apidoc\Method("GET")
     * @Apidoc\Url("/admin/role/options")
     * @Apidoc\Desc("获取启用角色列表，供用户表单选择")
     */
    public function options(Request $request): Response
    {
        // 只返回当前管理员可分配的角色，避免暴露无权授予的角色
        $assignable = RbacService::assignableRoleIds((int) ($request->adminId ?? 0));
        $roles = AdminRole::where('status', 1)->whereIn('id', $assignable)->orderBy('id', 'asc')->get(['id', 'name', 'slug']);

        return $this->success(
            $roles->map(fn ($role) => [
                'id'   => $this->encodeId((int) $role->id),
                'name' => $role->name,
                'slug' => $role->slug,
            ])->values()->all()
        );
    }

    /**
     * @Apidoc\Title("创建角色")
     * @Apidoc\Group("角色管理")
     * @Apidoc\Method("POST")
     * @Apidoc\Url("/admin/role")
     * @Apidoc\Desc("创建新角色并同步权限")
     * @Apidoc\Param("name", type="string", require=true, desc="角色名称")
     * @Apidoc\Param("slug", type="string", require=true, desc="角色标识")
     * @Apidoc\Param("description", type="string", require=false, desc="角色描述")
     * @Apidoc\Param("status", type="int", require=false, desc="状态", default="1")
     * @Apidoc\Param("permission_ids", type="array", require=false, desc="权限ID数组")
     */
    public function store(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:50',
            'slug' => 'required|string|max:50',
            'description' => 'string|max:255',
            'status' => 'in:0,1',
            'permission_ids' => 'array',
        ]);

        if ($validator->fails()) {
            return $this->fail($validator->errors()->first(), 422);
        }

        try {
            $permissionIds = $this->decodePermissionIds($request);
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422);
        }

        $adminId = (int) ($request->adminId ?? 0);
        if ($permissionIds !== null && !RbacService::canGrantPermissions($adminId, $permissionIds)) {
            return $this->fail('无权授予超出自身权限的权限', 403);
        }

        if (AdminRole::where('slug', $request->input('slug'))->exists()) {
            return $this->fail('角色标识已存在', 422);
        }

        $role = new AdminRole();
        $role->id = $this->generateId();
        $role->name = $request->input('name');
        $role->slug = $request->input('slug');
        $role->description = $request->input('description', '');
        $role->status = (int) $request->input('status', 1);
        $role->save();

        // 同步权限（hashid → int）
        if ($permissionIds !== null) {
            $role->permissions()->sync($permissionIds);
        }

        RbacService::invalidatePermissionCaches();

        return $this->success($this->encodeIds($role->toArray()), '创建成功');
    }

    /**
     * @Apidoc\Title("更新角色")
     * @Apidoc\Group("角色管理")
     * @Apidoc\Method("PUT")
     * @Apidoc\Url("/admin/role/{id}")
     * @Apidoc\Desc("更新指定角色信息并同步权限")
     * @Apidoc\Param("id", type="string", require=true, desc="角色hashid")
     * @Apidoc\Param("name", type="string", require=false, desc="角色名称")
     * @Apidoc\Param("description", type="string", require=false, desc="角色描述")
     * @Apidoc\Param("status", type="int", require=false, desc="状态")
     * @Apidoc\Param("permission_ids", type="array", require=false, desc="权限ID数组")
     */
    public function update(Request $request, string $id): Response
    {
        $id = $this->decodeIdOrFail($id);
        if ($id instanceof Response) {
            return $id;
        }
        $role = AdminRole::find($id);
        if (!$role) {
            return $this->fail('角色不存在', 404);
        }
        if ($role->slug === 'super_admin') {
            return $this->fail('超级管理员不可编辑', 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:50',
            'description' => 'string|max:255',
            'status' => 'in:0,1',
            'permission_ids' => 'array',
        ]);

        if ($validator->fails()) {
            return $this->fail($validator->errors()->first(), 422);
        }

        try {
            $permissionIds = $this->decodePermissionIds($request);
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422);
        }

        $adminId = (int) ($request->adminId ?? 0);
        $currentPermissionIds = $role->permissions()->get()
            ->map(static fn ($perm) => (int) $perm->id)
            ->all();
        $touchedPermissionIds = array_values(array_unique(array_merge(
            $currentPermissionIds,
            $permissionIds ?? []
        )));
        if (!RbacService::canGrantPermissions($adminId, $touchedPermissionIds)) {
            return $this->fail('无权修改超出自身权限的角色', 403);
        }

        $role->name = $request->input('name') ?? $role->name;
        $role->description = $request->input('description') ?? $role->description;
        $role->status = $request->input('status') === null ? (int) $role->status : (int) $request->input('status');
        $role->save();

        if ($permissionIds !== null) {
            $role->permissions()->sync($permissionIds);
        }

        RbacService::invalidatePermissionCaches();

        return $this->success($this->encodeIds($role->toArray()), '更新成功');
    }

    /**
     * @Apidoc\Title("删除角色")
     * @Apidoc\Group("角色管理")
     * @Apidoc\Method("DELETE")
     * @Apidoc\Url("/admin/role/{id}")
     * @Apidoc\Desc("删除指定角色，需密码二次确认")
     * @Apidoc\Param("id", type="string", require=true, desc="角色hashid")
     * @Apidoc\Param("password", type="string", require=true, desc="当前管理员密码")
     */
    public function destroy(Request $request, string $id): Response
    {
        $id = $this->decodeIdOrFail($id);
        if ($id instanceof Response) {
            return $id;
        }
        $role = AdminRole::find($id);
        if (!$role) {
            return $this->fail('角色不存在', 404);
        }
        if ($role->slug === 'super_admin') {
            return $this->fail('超级管理员不可删除', 403);
        }

        $adminId = (int) ($request->adminId ?? 0);
        $currentPermissionIds = $role->permissions()->get()
            ->map(static fn ($perm) => (int) $perm->id)
            ->all();
        if (!RbacService::canGrantPermissions($adminId, $currentPermissionIds)) {
            return $this->fail('无权删除超出自身权限的角色', 403);
        }

        $error = $this->confirmPassword($adminId, $request->input('password', ''), $request);
        if ($error !== null) {
            return $this->fail($error, 422);
        }

        $role->permissions()->detach();
        $role->users()->detach();
        $role->delete();

        RbacService::invalidatePermissionCaches();

        return $this->success([], '删除成功');
    }

    /**
     * 解码并校验 permission_ids；返回 null 表示请求未携带该字段
     *
     * @return int[]|null
     * @throws InvalidArgumentException 权限 ID 无法解码或不存在
     */
    private function decodePermissionIds(Request $request): ?array
    {
        $permissionIds = $request->input('permission_ids');
        if ($permissionIds === null) {
            return null;
        }
        if (!is_array($permissionIds)) {
            throw new InvalidArgumentException('权限ID格式错误');
        }

        $ids = [];
        foreach ($permissionIds as $hashid) {
            if (!is_string($hashid)) {
                throw new InvalidArgumentException('权限ID格式错误');
            }
            $ids[] = $this->decodeId($hashid);
        }
        $ids = array_values(array_unique($ids));

        if ($ids !== [] && AdminPermission::whereIn('id', $ids)->count() !== count($ids)) {
            throw new InvalidArgumentException('权限不存在');
        }

        return $ids;
    }
}
