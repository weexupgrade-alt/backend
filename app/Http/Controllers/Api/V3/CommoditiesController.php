<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Services\InterfaceV3\CommoditiesService;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CommoditiesController extends ApiController
{
    protected CommoditiesService $commoditiesService;

    public function __construct(CommoditiesService $commoditiesService)
    {
        $this->commoditiesService = $commoditiesService;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param Request $request
     * @return JsonResponse
     * 获取产品列表
     * @throws ValidationException
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'barCode' => 'string',
            'SKU'     => 'string',
            'name'    => 'string',
            'erpName' => 'required|string',
        ], [
            'barCode.string'   => '条形码必须是字符串',
            'SKU.string'       => 'SKU必须是字符串',
            'name.string'      => '名称必须是字符串',
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string'   => 'ERP名称必须是字符串',
        ]);
        $barCode = $request->input('barCode', '');
        $SKU = $request->input('SKU', '');
        $name = $request->input('name', '');
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $commodities = $this->commoditiesService->index($barCode, $SKU, $name);

        return response()->json($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $key
     * @param Request $request
     * @return JsonResponse
     * 获取产品列表详情
     * @throws ValidationException
     */
    public function show($key, Request $request): JsonResponse
    {

        $this->validate($request, [
            'erpName' => 'required|string',
        ], [
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string' => 'ERP名称必须是字符串',
        ]);
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $commodity = $this->commoditiesService->show($key);
        return response()->json($commodity);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException
     * 查询库存产品列表
     */
    public function stockInfoList(Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'     => 'required|string',
        ], [
            'erpName.required'    => 'ERP名称必须填写',
            'erpName.string'      => 'ERP名称必须是字符串',
        ]);
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $commodities = $this->commoditiesService->stockInfoList($warehouseId);
        return response()->json($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $key
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException
     * 查询库存产品详情
     */
    public function stockInfo($key, Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'     => 'required|string',
        ], [
            'erpName.required'    => 'ERP名称必须填写',
            'erpName.string'      => 'ERP名称必须是字符串',
        ]);
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $erpName = request('erpName');

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $commodityList = $this->commoditiesService->stockInfo($key, $warehouseId);
        return response()->json($commodityList);
    }
}
