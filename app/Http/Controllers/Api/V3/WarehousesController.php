<?php

namespace App\Http\Controllers\Api\V3;

use App\Warehouse;
use Illuminate\Http\JsonResponse;

class WarehousesController extends ApiController
{
    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @return JsonResponse
     * 获取仓库列表
     */
    public function index(): JsonResponse
    {
        $warehouses = Warehouse::getActiveWarehouses();
        return response()->json($warehouses);
    }
}
