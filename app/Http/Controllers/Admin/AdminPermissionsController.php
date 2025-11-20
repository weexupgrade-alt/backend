<?php

namespace App\Http\Controllers\Admin;

use App\Models\Acl\AdminPermission;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminPermissionsController\DestroyRequest;
use App\Http\Requests\Admin\AdminPermissionsController\StoreRequest;
use App\Http\Requests\Admin\AdminPermissionsController\UpdateRequest;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\InvalidCastException;

class AdminPermissionsController extends Controller
{
    /**
     * 获取完整权限树形结构
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function tree()
    {
        /** @phpstan-ignore-next-line */
        $tree = AdminPermission::query()->get()->toTree();
        return $this->response($tree);
    }

    /**
     * 创建新权限节点
     * @param StoreRequest $request
     * @return JsonResponse
     * @throws ValidationException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws BindingResolutionException
     */
    public function store(StoreRequest $request)
    {
        $validated = $request->validated();
        $validated['depend_permissions'] = $validated['depend_permissions'] ?? [];
        $validated['values'] = $validated['values'] ?? [];
        $validated['related_menus'] = $validated['related_menus'] ?? [];

        $permission = new AdminPermission($validated);
        if ($request->has('parent_id')) {
            $parent = AdminPermission::findOrFail($request->parent_id);
            $parent->children()->save($permission);
        } else {
            $permission->save();
        }

        return $this->response();
    }

    /**
     * 更新权限节点
     * @param UpdateRequest $request
     * @return JsonResponse
     * @throws ValidationException
     * @throws BindingResolutionException
     */
    public function update(UpdateRequest $request)
    {
        $validated = $request->validated();
        $validated['depend_permissions'] = $validated['depend_permissions'] ?? [];
        $validated['values'] = $validated['values'] ?? [];
        $validated['related_menus'] = $validated['related_menus'] ?? [];
        $permission = $request->offsetGet('permission');
        unset($validated['permission']);

        $permission->update($validated);
        return $this->response();
    }

    // 删除权限节点（会级联删除子节点）
    public function destroy(DestroyRequest $request)
    {
        $permission = $request->offsetGet('permission');
        $permission->delete();
        return $this->response();
    }
}
