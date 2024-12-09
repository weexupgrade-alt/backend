<?php

namespace App\Http\Controllers\Api\V1;

use App\Warehouse;

class WarehousesController extends ApiController
{
    /*
     * 获取仓库列表
     * path: /api/v1/warehouses
     */
    public function index()
    {
        $warehouses = Warehouse::getActiveWarehouses();
        return response()->json($warehouses);
    }
}
