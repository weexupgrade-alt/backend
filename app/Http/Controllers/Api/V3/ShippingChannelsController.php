<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Http\Requests\Api\V3\ShippingChargeCalculateRequest;
use App\Services\InterfaceV3\ShippingChannelsService;
use Illuminate\Http\JsonResponse;
use App\Exceptions\LogicException;
use App\User;
use Illuminate\Support\Facades\Auth;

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
     * @throws LogicException
     */
    public function index(): JsonResponse
    {
        $shippingChannelKey = request('shippingChannelKey', '');
        $erpName = request('erpName');
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        if (!$erpName) {
            throw new LogicException('ERP名称必须填写');
        }
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }

        $channels = $this->shippingChannelsService->channelsList($shippingChannelKey, $warehouseId);

        return $this->response($channels);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/6
     * @param ShippingChargeCalculateRequest $request
     * @return JsonResponse
     * @throws LogicException
     * 运费计算
     */
    public function shippingChargeCalculate(ShippingChargeCalculateRequest $request): JsonResponse
    {
        $countryCode = $request->query('countryCode', $request['countryCode']);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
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
