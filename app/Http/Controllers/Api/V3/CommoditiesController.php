<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Http\Requests\Api\V3\CommoditiesIndexRequest;
use App\Http\Requests\Api\V3\CommodityStockInfoIndexRequest;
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
     * @param CommoditiesIndexRequest $request
     * @return JsonResponse
     * 获取产品列表
     * @throws ValidationException|LogicException
     */
    public function index(CommoditiesIndexRequest $request): JsonResponse
    {
        $barCodeOrSKU = $request->input('barCodeOrSKU', '');
        $name = $request->input('name', '');
        $isEnabled = $request->input('isEnabled');
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $commodities = $this->commoditiesService->index($barCodeOrSKU, $name, $isEnabled);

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
     * @param CommodityStockInfoIndexRequest $request
     * @return JsonResponse
     * @throws LogicException 查询库存产品列表
     */
    public function stockInfoList(CommodityStockInfoIndexRequest $request): JsonResponse
    {
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $commodities = $this->commoditiesService->stockInfoList($request);
        return $this->response($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCodeOrSKU
     * @param CommodityStockInfoIndexRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function stockInfo(string $barCodeOrSKU, Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'     => 'required|string',
            'warehouseId' => 'integer|nullable',
            'barCodeOrSKU' => 'string|nullable',
        ], [
            'erpName.required'    => 'ERP名称必须填写',
            'erpName.string'      => 'ERP名称必须是字符串',
            'warehouseId.integer' => '仓库ID必须是整数',
        ]);
        $erpName = request('erpName');
        $warehouseId = request('warehouseId');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }

        $commodityList = $this->commoditiesService->stockInfo($barCodeOrSKU, $warehouseId);
        return $this->response($commodityList);
    }
}
