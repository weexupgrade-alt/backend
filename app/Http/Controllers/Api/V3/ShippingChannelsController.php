<?php

namespace App\Http\Controllers\Api\V3;

use AlibabaCloud\Cassandra\V20190101\DeleteDataCenter;
use App\Commodity;
use App\Services\InterfaceV3\ShippingChannelsService;
use Illuminate\Http\JsonResponse;
use App\Exceptions\LogicException;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $key = request('key', '');
        $erpName = request('erpName');
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        if (!$erpName) {
            throw new LogicException('ERP名称必须填写');
        }
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }

        $channels = $this->shippingChannelsService->channelsList($key, $warehouseId);

        return $this->response($channels);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/6
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException
     * 运输费用计算
     */
    public function shippingChargeCalculate(Request $request): JsonResponse
    {
        $this->validate($request, [
            'countryCode' => 'required',
            'postalCode'  => 'required',
            'weight'       => 'required',
            'length'       => 'required',
            'height'       => 'required',
            'width'        => 'required',
            'state'        => 'required',
            'erpName'      => 'required|string',
        ], [
            'countryCode.required' => '未填写国家代码',
            'postalCode.required'  => '未填写目的地邮编',
            'weight.required'       => '未填写重量',
            'length.required'       => '未填写长度',
            'height.required'       => '未填写高',
            'width.required'        => '未填写宽',
            'state.required'        => '未填写目的地州',
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $countryCode = $request->query('countryCode', $request['countryCode']);
        $warehouseId = $request->query('warehouseId', Commodity::currentWarehouse());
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
