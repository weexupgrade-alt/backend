<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\WarehouseCommoditiesTrait;
use App\Services\InterfaceV3\CommoditiesService;
use App\User;
use App\Warehouse;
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
     * @throws ValidationException|LogicException
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'barCode' => 'string',
            'SKU'     => 'string',
            'name'    => 'string',
            'isEnabled' => 'string|in:enabled,disabled',
            'erpName' => 'required|string',
        ], [
            'barCode.string'   => '条形码必须是字符串',
            'SKU.string'       => 'SKU必须是字符串',
            'name.string'      => '名称必须是字符串',
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string'   => 'ERP名称必须是字符串',
            'isEnabled.string' => '状态必须是字符串',
            'isEnabled.in'     => '状态必须是enabled或disabled',
        ]);
        $barCode = $request->input('barCode', '');
        $SKU = $request->input('SKU', '');
        $name = $request->input('name', '');
        $erpName = $request->input('erpName', '');
        $isEnabled = $request->input('isEnabled', null);
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $commodities = $this->commoditiesService->index($barCode, $SKU, $name, $isEnabled);

        return $this->response($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $barCodeOrSKU
     * @param Request $request
     * @return JsonResponse
     * 获取产品列表详情
     * @throws ValidationException
     * @throws LogicException
     */
    public function show($barCodeOrSKU, Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName' => 'required|string',
        ], [
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string' => 'ERP名称必须是字符串',
        ]);
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        if (!$barCodeOrSKU) {
            throw new LogicException('产品条形码或SKU不能为空');
        }
        $commodity = $this->commoditiesService->show($barCodeOrSKU);
        return $this->response($commodity);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException
     * @throws LogicException
     * 查询库存产品列表
     */
    public function stockInfoList(Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'           => 'required|string',
            'multiSkuOrBarCode' => 'string',
            'name'              => 'string',
            'isEnabled'         => 'string|in:enabled,disabled',
        ], [
            'erpName.required'         => 'ERP名称必须填写',
            'erpName.string'           => 'ERP名称必须是字符串',
            'multiSkuOrBarCode.string' => 'SKU或条形码必须是字符串',
            'name.string'              => '名称必须是字符串',
            'isEnabled.string'         => '状态必须是字符串',
            'isEnabled.in'             => '状态必须是enabled或disabled',
        ]);
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = request('multiSkuOrBarCode', null);
        $name = request('name', null);
        $isEnabled = request('isEnabled', null);
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $commodities = $this->commoditiesService->stockInfoList($warehouseId, $multiSkuOrBarCode, $name, $isEnabled);
        return $this->response($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $barCodeOrSKU
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException 查询库存产品详情
     * @throws LogicException
     */
    public function stockInfo($barCodeOrSKU, Request $request): JsonResponse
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
            throw new LogicException('不支持的ERP, 请联系客服');
        }

        $commodityList = $this->commoditiesService->stockInfo($barCodeOrSKU, $warehouseId);
        return $this->response($commodityList);
    }
}
