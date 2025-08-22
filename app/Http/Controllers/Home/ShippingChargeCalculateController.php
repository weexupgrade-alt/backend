<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Helper;
use App\Models\ChargeCalculator\ChargeCalculatorQueryOrder;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ShippingChargeCalculateController extends BaseController
{
    public function index()
    {
        return $this->response();
    }

    /**
     * 预估运输费用
     *
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $this->validate($request, [
            'country_code' => 'required',
            'postal_code'  => 'required',
            'state'        => 'required',
            'weight'       => 'required',
            'width'        => 'required',
            'length'       => 'required',
            'height'       => 'required',
        ]);

        $inputs = $request->only(['country_code', 'postal_code', 'state', 'weight', 'width', 'length', 'height']);
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId);
        $warehouseCountry = $warehouse->country;

        [$inputs['length'], $inputs['width'], $inputs['height']] = Helper::fixAllDimensions(
            $inputs['length'],
            $inputs['width'],
            $inputs['height'],
            'shipping-charge-calc'
        );

        // 过滤掉禁用的渠道和用户自定义的渠道
        $channels = ShippingChannel::all(Auth::user()->id, $warehouseId)
            ->filter(fn($channel) => $channel->getAttribute('disabled') != 'true' && !$channel->isUserDefined());

        // 过滤掉仓库不支持的渠道
        $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        $channels = $channels->filter(fn($channel) => in_array($channel->getAttribute('key'), $channelKeys));

        // 区分国内国际渠道
        $isInternational = $inputs['country_code'] != $warehouseCountry;
        $channels = $channels->filter(fn($channel) => $isInternational
            ? $channel->getAttribute('international_channel', false)
            : $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false));

        $lang = app()->getLocale();
        $mapping = TemuTools::getChargeNamesMapping('chinese_name', 'english_name');
        $res = $channels->map(function ($channel) use ($inputs, $warehouseId, $lang, $mapping) {
            try {
                $order = new ChargeCalculatorQueryOrder([
                    'shipping_channel_key'  => $channel->getAttribute('key'),
                    'warehouse_id'          => $warehouseId,
                    'shipping_channel_meta' => null,
                    'order_type'            => OutboundOrder::TYPE_OUTBOUND_ORDER,
                    'is_sigcon'             => false,
                    /** @psalm-suppress UndefinedClass */
                    'user_id'               => Auth::user()->id,
                ]);

                $address = (object)[
                    'country'      => $inputs['country_code'],
                    'contact_name' => 'charge-calculator',
                    'state'        => $inputs['state'],
                    'city'         => 'city',
                    'street1'      => 'street1',
                    'postal_code'  => $inputs['postal_code']
                ];

                $commodity = new Commodity();
                $commodity->fill([
                    'weight' => $inputs['weight'],
                    'length' => $inputs['length'],
                    'width'  => $inputs['width'],
                    'height' => $inputs['height']
                ]);

                $order->setMockOrderAddress($address);
                $order->setCurrency();
                $order->setItems(collect([(object)['commodity_id' => $commodity->id, 'commodity' => $commodity, 'count' => 1]]));
                $order->validateShippingChannel();

                $priceTable = $order->getPriceTableAttribute();
                $feeList = [
                    'sum'    => $priceTable['sum'] ?? 0,
                    'detail' => collect($priceTable['items'])->map(fn($item) => [
                        'fee'     => $item['price'] ?? 0,
                        'feeCode' => $lang == 'en_US' ? $mapping[$item['name']] : $item['name'],
                    ])->values()->toArray()
                ];

                return [
                    'key'    => $channel->getAttribute('key'),
                    'name'   => $channel->getAttribute('name'),
                    'price'  => $feeList,
                    'errors' => ''
                ];
            } catch (Throwable $th) {
                return [
                    'key'    => $channel->getAttribute('key'),
                    'name'   => $channel->getAttribute('name'),
                    'price'  => [],
                    'errors' => $th->getMessage()
                ];
            }
        })->values()->toArray();

        return $this->response($res);
    }
}
