<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Http\Requests\Api\V3\ErpNameIsWareHouseIdRequest;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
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
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(
            array_merge(
                GeneralParameterValidationParams::validateErpName(),
                GeneralParameterValidationParams::validateLimit()
            ),
            array_merge(
                GeneralParameterValidationParams::$validateErpNameMessage,
                GeneralParameterValidationParams::$validateLimitMessage
            )
        );
        $warehouses = Warehouse::query()
            ->where('active', true)
            ->orderBy('code', 'asc')->paginate($request->input('limit', 50));
        return $this->response($warehouses->items());
    }

    /**
     * @param ErpNameIsWareHouseIdRequest $request
     * @return JsonResponse
     * @throws ApiV3Exception
     * 设置用户默认仓库
     */
    public function setDefault(ErpNameIsWareHouseIdRequest $request): JsonResponse
    {
        $warehouseId = $request->input('warehouseId');
        $warehouse = Warehouse::query()->find($warehouseId);
        if (!$warehouse) {
            throw new ApiV3Exception('仓库不存在');
        }
        $user = Auth::user();
        $user->default_warehouse = $warehouseId;
        $user->save();
        return $this->response();
    }
}
