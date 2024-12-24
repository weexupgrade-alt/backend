<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\User;
use App\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class WarehousesController extends ApiController
{
    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @return JsonResponse
     * 获取仓库列表
     * @throws ValidationException|LogicException
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $warehouses = Warehouse::getActiveWarehouses();
        return $this->response($warehouses);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * 设置用户默认仓库
     */
    public function setDefault(Request $request): JsonResponse
    {
        $this->validate($request, [
            'warehouseId' => 'required|integer',
            'erpName'     => 'required|string',
        ], [
            'warehouseId.required' => '目标仓库ID必须填写',
            'warehouseId.integer'  => '目标仓库ID必须是整数',
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $warehouseId = $request->input('warehouseId');
        $warehouse = Warehouse::query()->find($warehouseId);
        if (!$warehouse) {
            throw new LogicException('仓库不存在');
        }
        $user = Auth::user();
        $user->default_warehouse = $warehouseId;
        $user->save();
        return $this->response();
    }
}
