<?php

namespace App\Http\Middleware;

use Auth;
use Closure;
use App\Helper;

class AdminMiddleware
{
    public function handle($request, Closure $next)
    {
        if (Auth::guard('admin')->guest()) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        $currentAdmin = Auth::guard('admin')->user();

        // 没有切换仓库的权限，则不接受修改仓库的传参
        if (!$currentAdmin->can("admin.warehouse-address.set-default", $request->input("warehouseId"))) {
            $request->merge(['warehouseId' => $currentAdmin->default_warehouse]);
        }

        $route = $request->route()->getName();
        $currentWarehouse = $request->input("warehouseId");

        // 导出Excel的权限独立于查看列表
        if ($request->input("exportExcel", false)) {
            $route .= ".export-excel";
        }

        if (!$currentAdmin->can($route, $currentWarehouse)) {
            return response()->json([
                'data' => ['redirect' => 'admin.dashboard'],
                'meta' => [],
                'message' => '无权限，操作被拒绝，请联系管理员。',
                'code' => 422,
            ], 422, [], JSON_UNESCAPED_UNICODE);
        }

        return $next($request);
    }
}
