<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\Services\ShippingChannelsService;
use App\Http\Requests\Api\V3\ShippingChargeCalculateRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingChannelsController extends ApiController
{
    protected ShippingChannelsService $shippingChannelsService;

    public function __construct(ShippingChannelsService $shippingChannelsService)
    {
        $this->shippingChannelsService = $shippingChannelsService;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/6
     * @return JsonResponse
     * 根据渠道编号，中文名称或英文名称查询渠道信息，
     * 若不提供，则返回所有渠道信息。
     * 运输渠道查询
     * path: /api/v3/shipping-channels
     */
    public function index(Request $request): JsonResponse
    {
        $shippingChannelKey = request('shippingChannelKey');
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $channels = $this->shippingChannelsService->channelsList($warehouseId, $shippingChannelKey);

        return $this->response($channels);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/6
     * @param ShippingChargeCalculateRequest $request
     * @return JsonResponse
     * @throws LogicException|ApiV3Exception
     * 运费计算
     */
    public function shippingChargeCalculate(ShippingChargeCalculateRequest $request): JsonResponse
    {
        $countryCode = $request->query('countryCode', $request['countryCode']);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $channelPrice = $this->shippingChannelsService->shippingChargeCalculate(
            $countryCode,
            $request->query('postalCode', $request['postalCode']),
            $request->query('weight', $request['weight']),
            $request->query('length', $request['length']),
            $request->query('height', $request['height']),
            $request->query('width', $request['width']),
            $request->query('state', $request['state']),
            $warehouseId,
        );

        return $this->response($channelPrice);
    }
}
