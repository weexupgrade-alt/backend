<?php

namespace App\Http\Controllers\Api\V2;

use App\Warehouse;

/**
 * @deprecated v2 接口的初衷应该不包含这个接口，是从v1直接复制过来了
 */
class WarehousesController extends ApiController
{
    /*
     * 获取仓库列表
     * path: /api/v1/warehouses
     */
    public function index()
    {
        \App\Helper::deprecatedLog('v2.WarehousesController.index');
        $warehouses = Warehouse::getActiveWarehouses();
        return response()->json($warehouses);
    }
}
