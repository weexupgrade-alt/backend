<?php

namespace App\Http\Controllers\Api\V2;

use App\Warehouse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class WarehousesController extends ApiController
{
    /*
     * 获取仓库列表
     * path: /api/v1/warehouses
     */
    public function index()
    {
        $warehouses = Warehouse::select(['id', 'country', 'code'])->get();
        return response()->json($warehouses);
    }
}
