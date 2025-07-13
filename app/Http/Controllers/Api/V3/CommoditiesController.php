<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Http\Controllers\Api\V3\Services\CommoditiesService;
use App\Http\Requests\Api\V3\CommoditiesCreateRequest;
use App\Http\Requests\Api\V3\CommoditiesIndexRequest;
use App\Http\Requests\Api\V3\CommodityStockInfoIndexRequest;
use App\Http\Requests\Api\V3\ErpNameWareHouseIdRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
     */
    public function index(CommoditiesIndexRequest $request): JsonResponse
    {
        $barCodeOrSKU = $request->input('barCodeOrSKU');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $commodities = $this->commoditiesService->index($request, $barCodeOrSKU, $name, $isEnabled);

        return $this->response($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param $barCodeOrSKU
     * @param Request $request
     * @return JsonResponse
     * 获取产品列表详情
     */
    public function show($barCodeOrSKU, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $commodity = $this->commoditiesService->show($barCodeOrSKU);
        return $this->response($commodity);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param CommodityStockInfoIndexRequest $request
     * @return JsonResponse
     */
    public function stockInfoList(CommodityStockInfoIndexRequest $request): JsonResponse
    {
        $commodities = $this->commoditiesService->stockInfoList($request);
        return $this->response($commodities);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/7
     * @param string $barCodeOrSKU
     * @param ErpNameWareHouseIdRequest $request
     * @return JsonResponse
     * @throws ApiV3Exception
     */
    public function stockInfo(string $barCodeOrSKU, ErpNameWareHouseIdRequest $request): JsonResponse
    {
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse()) ?? 1;
        $commodityList = $this->commoditiesService->stockInfo($barCodeOrSKU, $warehouseId);
        return $this->response($commodityList);
    }

    /**
     * 创建产品
     *
     * User: Yan
     * DateTime: 2025/07/09
     * @throws ApiV3Exception
     */
    public function store(CommoditiesCreateRequest $request): JsonResponse
    {
        $data = $request->all();
        $data['user_id'] = auth()->id();
        $data['category_id'] = $request['categoryId'];
        $data['lower_than'] = $request['lowerThan'] ?? null;
        $commodity = $this->commoditiesService->store($data);
        return $this->response($commodity);
    }
}
