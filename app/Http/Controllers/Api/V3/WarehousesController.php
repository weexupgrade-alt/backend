<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\User;
use App\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
}
