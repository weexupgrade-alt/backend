<?php

namespace App\Http\Controllers\Api\V1;

use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Internal\Logistics\LogisticsService;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;

class OutboundOrdersController extends ApiController
{
    protected $baseQuery;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->baseQuery = OutboundOrder::with([
                'items.commodity',
                'shipTo',
            ])->where('user_id', Auth::user()->id)
            ->where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER); // 这样只读取原小包订单
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $startDate = $request->input('from');
        $endDate = $request->input('to');
        $orderIds = $request->input('orderIds');

        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        if ($startDate) {
            $from = Carbon::parse($startDate)->startOfDay();
            $to = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::now();
            $this->baseQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($warehouseId) {
            $this->baseQuery->where('warehouse_id', $warehouseId);
        }

        if ($orderIds) {
            $orderIds = explode(",", $orderIds);
            if (count($orderIds) > 50) {
                return response()->json(['message' => '指定订单ID总数不能超过50个'], 400);
            }
            $this->baseQuery->whereIn('orderId', collect($orderIds)->filter());
        }

        $data = $this->baseQuery->simplePaginate($request->get('limit', 15));

        return response()->json($data->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray());
    }

    public function show($orderId)
    {
        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $order = $this->baseQuery->where('orderId', $orderId)->first();
        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认订单号'], 400);
        }
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray());
    }


    /**
     * @param $erpOrderId
     * @return \Illuminate\Http\JsonResponse
     */
    public function erpShow($erpOrderId)
    {
        $erpOrderId = request('erp_order_id');

        if (!$erpOrderId) {
            return response()->json(['message' => 'ERP订单号必须填写'], 400);
        }

        // 只支持店小秘的订单查询
        $order = $this->baseQuery->where('erp_order_id', $erpOrderId)->where('erp_name', User::ERP_DIANXIAOMI)->first();
        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认订单号'], 400);
        }
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray());
    }

    public function cancel(Request $request)
    {
        $items = $request->json('orderIds');

        if (empty($items) || count($items) == 0) {
            return response()->json(['message' => '订单号必须填写'], 400);
        }

        $items = collect($items);
        $res = null;

        DB::transaction(function () use ($items, &$res) {
            try {
                $res = ['message' => '取消成功'];

                $orderIds = $items->filter(function ($value, $key) {
                    return starts_with($value, OutboundOrder::getOrderIdPrefix());
                })->all();
                $primaryIds = $items->filter(function ($value, $key) {
                    return is_numeric($value);
                })->all();

                $orders = $this->baseQuery->canDeleted()->where(function ($query) use ($orderIds, $primaryIds) {
                    $query->whereIn('orderId', $orderIds)
                        ->orWhereIn('id', $primaryIds);
                })->get();

                if ($orders->isNotEmpty()) {
                    foreach ($orders as $order) {
                        if ($order->isTemuOrder()) {
                            continue;
                        }
                        $order->delete();
                        $res["orderIds"][] = $order->orderId;
                    }
                }
            } catch (\Exception $ex) {
                throw new LogicException('取消失败，请检查订单号');
            }
        });

        if (key_exists('orderIds', $res) === false) {
            return response()->json(['message' => '取消失败'], 400);
        }

        return response()->json($res, 200);
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only([
            'ref_no',
            'is_package',
            'erp_name',
            'erp_order_id',
            'shop_name',
            'shipping_channel_key',
            'remark',
            'package_type'
        ]);
        $warehouseId = $request->input('warehouse_id');

        $packageType = $request->json('package_type');
        if ($packageType && !OutboundOrder::isValidPackageTypes($packageType)) {
            return response()->json(['message' => '包材类型提交错误'], 400);
        }

        $shippingChannel = ShippingChannel::get(
            $request->json('shipping_channel_key'),
            Auth::user()->id,
            $warehouseId
        );

        if (
            $shippingChannel->getAttribute('disabled') == 'true' ||
            !WarehouseShippingChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'), true)
        ) {
            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
        }

        if (!isset($orderData['erp_name']) || !isset($orderData['erp_order_id'])) {
            return response()->json(['message' => 'ERP名称或ERP订单ID必须填写'], 400);
        }

        if (!User::isERPSupported($orderData['erp_name'])) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        if (!$warehouseId || !Warehouse::isSupported($warehouseId)) {
            return response()->json(['message' => '仓库ID未填写或仓库ID非法'], 400);
        }

        if (!$addressData) {
            throw new LogicException('未填写收件人信息');
        }

        if (!isset($addressData['contact_name'])) {
            throw new LogicException('未填写收件人名称');
        }

        if (!isset($addressData['country'])) {
            throw new LogicException('未填写收件人国家');
        }

        $countries = config('countries');
        if (!isset($countries[$addressData['country']])) {
            throw new LogicException(__("exceptions.country-code-error"));
        }

        if (!isset($addressData['city'])) {
            throw new LogicException('未填写收件人城市');
        }

        if (!isset($addressData['state'])) {
            throw new LogicException('未填写收件人州');
        }

        if (!isset($addressData['street1'])) {
            throw new LogicException('未填写收件人地址1');
        }

        if (!isset($addressData['postal_code'])) {
            throw new LogicException('未填写收件人邮编');
        }

        if (!$items) {
            throw new LogicException('未填写订单货物信息');
        }

        $res = null;

        DB::transaction(function () use ($orderData, $items, $addressData, $warehouseId, &$res, $shippingChannel) {
            try {
                $order = new OutboundOrder(array_merge($orderData, [
                    'warehouse_id' => $warehouseId,
                    'is_package' => isset($orderData['package_type']) && $orderData['package_type'] != null ? true : false
                ]));
                $order->user_id = Auth::user()->id;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items as $item) {
                    if (!isset($item['key'])) {
                        throw new LogicException('请填写商品ID');
                    }

                    $id = $item['key'];

                    $commodity = CommodityWarehouse::where('commodity_id', $id)
                        ->where('warehouse_id', $warehouseId)
                        ->whereHas('commodity', function ($q) {
                            $q->where('user_id', Auth::user()->id);
                        })
                        ->first();

                    if (is_null($commodity)) {
                        throw new LogicException('ID为 ' . $id . ' 的商品不存在 请核对');
                    }

                    if (!isset($item['count'])) {
                        throw new LogicException('请填写商品数量');
                    }

                    $count = $item['count'];

                    if ($count < 1) {
                        throw new LogicException('商品数量必须大于0');
                    }

                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $commodity->commodity_id;
                    $orderItem->count = $count;

                    $order->items()->save($orderItem);
                    $res = ["orderId" => $order->orderId];
                }
                $shippingChannel->verifyOrderShippingLimits($order);
            } catch (\Exception $ex) {
                throw new LogicException('创建失败: ' . $ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * @throws \Throwable
     * @deprecated 虚拟仓已废弃
     */
    public function dierctOrder(Request $request)
    {
        Helper::deprecatedLog('api_v1_outbound_orders_direct_order');
        throw new LogicException(__("exceptions.unactivated-direct-order-service"));
//        if (!Auth::user()->can_use_direct_order) {
//            throw new LogicException(__("exceptions.unactivated-direct-order-service"));
//        }
//
//        $warehouseId = $request->json('warehouse_id');
//        $addressData = $request->json('consigneeAddress');
//        $shippingChannelkey = $request->json('shipping_channel_key');
//        $weight = $request->json('weight');
//
//        $erpName = $request->json('erp_name');
//        $erpOrderId = $request->json('erp_order_id');
//
//        if (!$erpName || !$erpOrderId) {
//            return response()->json(['message' => 'ERP名称或ERP订单ID必须填写'], 400);
//        }
//
//        if (!User::isERPSupported($erpName)) {
//            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
//        }
//
//        if (!$weight && in_array($shippingChannelkey, DirectOrder::mixChannelKeys())) {
//            return response()->json(['message' => 'weight required.'], 400);
//        }
//
//        if (!$warehouseId) {
//            return response()->json(['message' => 'warehouse_id required.'], 400);
//        }
//
//        $channels = ShippingChannel::channelsByKeys(
//            DirectOrder::channelKeys(),
//            Auth::user()->id,
//            $warehouseId
//        )->map(function ($channel) {
//            $obj = $channel->toArray();
//            $obj['errors'] = [];
//            return $obj;
//        });
//
//        $status = 0;
//
//        foreach ($channels as $channel) {
//            if ($channel['key'] == $shippingChannelkey) {
//                $status = 1;
//            }
//        }
//
//        $shippingChannel = ShippingChannel::get(
//            $shippingChannelkey,
//            Auth::user()->id,
//            $warehouseId
//        );
//
//        if (
//            $shippingChannel->getAttribute('disabled') == 'true' || $status == 0
//            || !WarehouseShippingChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'), true)
//        ) {
//            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
//        }
//
//
//        $skuInfo = $request->json('sku_info');
//        if (strlen($skuInfo) > 30) {
//            return response()->json(['message' => 'SKU信息长度不能大于30'], 400);
//        }
//
//        if (!$addressData) {
//            throw new LogicException('未填写收件人信息');
//        }
//
//        if (!isset($addressData['contact_name'])) {
//            throw new LogicException('未填写收件人名称');
//        }
//
//        if (!isset($addressData['postal_code'])) {
//            throw new LogicException('未填写收件人邮编');
//        }
//
//        if (!isset($addressData['country'])) {
//            throw new LogicException('未填写收件人国家');
//        }
//
//        $countries = config('countries');
//
//        if (!isset($countries[$addressData['country']])) {
//            throw new LogicException(__("exceptions.country-code-error"));
//        }
//
//        if (!isset($addressData['city'])) {
//            throw new LogicException('未填写收件人城市');
//        }
//
//        if (!isset($addressData['state'])) {
//            throw new LogicException('未填写收件人州');
//        }
//
//        if (!isset($addressData['street1'])) {
//            throw new LogicException('未填写收件人地址1');
//        }
//
//        if ($warehouseId == 'auto') {
//            $warehouseId = $shippingChannel->getWarehouseId($addressData['postal_code'], $addressData['country']);
//        }
//
//        $orderData = [
//            'ref_no' => $request->json('ref_no'),
//            'shop_name' => $request->json('shop_name'),
//            'shipping_channel_key' => $shippingChannelkey,
//            'erp_name' => $erpName,
//            'erp_order_id' => $erpOrderId,
//            'remark' => $request->json('remark'),
//            'sku_info' => $request->json('sku_info'),
//            'warehouse_id' => $warehouseId,
//            'weight' => $weight,
//        ];
//
//        $res = null;
//
//        DB::transaction(function () use ($orderData, $addressData, &$res) {
//            try {
//                $order = new DirectOrder($orderData);
//                $order->user_id = Auth::user()->id;
//                $order->save();
//
//                $address = new OrderAddress($addressData);
//                $order->shipTo()->save($address);
//
//                $order->runEvent('confirm');
//
//                $res = [
//                    "orderId" => $order->orderId,
//                    'lable_image_url' => $order->label_image_url,
//                    'tracking_no' => $order->tracking_no
//                ];
//            } catch (\Exception $ex) {
//                Helper::WriteLog('direct_order_error', $ex->getLine() . ' :' . $ex->getTraceAsString());
//                throw new LogicException('创建失败: ' . $ex->getMessage(), 400);
//            }
//        });
//
//        return response()->json($res, 200);
    }

    public function getTrackStatus(Request $request)
    {
        $shippingChannelkey = $request->json('shipping_channel_key');
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = ShippingChannel::get($shippingChannelkey);
        $trackId = $request->json('track_id');

        $order = OutboundOrder::where('tracking_no', $trackId)->first();
        if (!$order) {
            throw new LogicException('订单不存在');
        }

        // 去掉渠道显性判断 USPS_PM 1. 物流查询公司 shippingapis
        // 去掉渠道显性判断 ZIPTO_PS 3. 物流查询公司 shippingapis
        // 去掉渠道显性判断 ZIPTO_LTWT 4. 物流查询公司 shippingapis
        // $uspsChannelkeys = ['ZIPTO_PS', 'ZIPTO_LTWT', 'USPS_PM'];
        // 去掉渠道显性判断 DHL_EC_EXP 2. 物流查询公司 dhl
        // 去掉渠道显性判断 DHL_EC_MAX 1. 物流查询公司 dhl
        // 去掉渠道显性判断 DHL_PARCEL_INT_DIRECT_PLT 1. 物流查询公司 dhl
        // 去掉渠道显性判断 DHL_PARCEL_INT_STANDARD_PLY 1. 物流查询公司 dhl
        // 去掉渠道显性判断 DHL_PACKET_INT_PKY 1. 物流查询公司 dhl
        // $dhlChannelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX', 'DHL_PARCEL_INT_DIRECT_PLT','DHL_PARCEL_INT_STANDARD_PLY', 'DHL_PACKET_INT_PKY'];
        // 去掉渠道显性判断 ZIPTO_EXP 5. 物流查询公司 osm
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS 4. 物流查询公司 osm
        // $osmChannelKeys = ['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        // $trackingQueryCompany = $shippingChannel->getAttribute('tracking_query_company');
        $trackingQueryCompany = $shippingChannel->getTrackingQueryCompany();
        if ('shippingapis' == $trackingQueryCompany) {
            $trackId = $order->tracking_no;
            $parmas = '<?xml version="1.0" encoding="UTF-8" ?><TrackRequest USERID="890PACIF5742"><TrackID ID="' . $trackId . '"></TrackID></TrackRequest>';
            $url = 'http://production.shippingapis.com/ShippingAPI.dll?API=TrackV2&xml=' . urlencode($parmas);

            $res = file_get_contents($url);

            $xml_parser = xml_parser_create();
            if (!xml_parse($xml_parser, $res, true)) {
                throw new LogicException('暂无物流信息');
            }

            $xml = simplexml_load_string($res);
            if (isset($xml->TrackInfo->Error)) {
                throw new LogicException('暂无物流信息');
            }

            $res = [];
            if (isset($xml->TrackInfo->TrackDetail)) {
                $res = (array)$xml->TrackInfo->TrackDetail;
            }
            $summary = (array)$xml->TrackInfo->TrackSummary;
            if (isset($summary[0])) {
                array_unshift($res, $summary[0]);
            }
            $res = array_reverse($res);
            $data['delivery_description'] = $res[0] ?? '';
            $data['delivery_status'] = $res[0] ?? '';
            return response()->json($data, 200);
        }

        if (null != $trackingQueryCompany) {
            $result = LogisticsService::getTrackingStatusV2($trackingQueryCompany, $order->warehouse_id, $order->tracking_no);
            $data = [];
            if (isset($result[0]['event_cn_description']) && isset($result[0]['event_time'])) {
                $data['delivery_description'] = $result[0]['event_time'];
                $data['delivery_status'] = $result[0]['event_cn_description'];
            }
            return response()->json($data, 200);
        }

        throw new LogicException('渠道不可用 请选择其他渠道');
    }
}
