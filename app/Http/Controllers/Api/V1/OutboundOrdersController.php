<?php

/**
 * Created by PhpStorm.
 * User: renyuan
 * Date: 14/05/2017
 * Time: 14:35
 */

namespace App\Http\Controllers\Api\V1;

use App\DirectOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\ShippingChannel;
use App\Warehouse;
use App\Commodity;
use App\CommodityWarehouse;
use DB;
use App\OutboundOrder;
use Auth;
use Carbon\Carbon;
use Cache;
use Illuminate\Http\Request;
use Excel;

class OutboundOrdersController extends ApiController
{
    protected $baseQuery;

    const USERNAME = 'pacificasiana.track';
    const PASSWORD = 'tbbaewpm';
    const CLIENT_ID = '35515';
    const PICKUP_ACCOUNT = '5329356';
    const DISTRIBUTION_CENTER = 'USORD1';

    const ENDPOINTS = [
        'get_token' => 'https://api.dhlglobalmail.com/v2/auth/access_token',
        'get_tack'  => 'https://api.dhlglobalmail.com/v2/mailitems/track'
    ];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->baseQuery = OutboundOrder::where('user_id', Auth::user()->id);
            return $next($request);
        });
    }

    /*
     * 出库单查询
     * path: /api/v1/outbound-orders?from=$from&to=$to{?limit=3}
     */
    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $startDate = $request->input('from');
        $endDate   = $request->input('to');
        $orderIds = $request->input('orderIds');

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

        $data = $this->baseQuery->paginate($request->get('limit', 15));

        return response()->json($data->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray());
    }

    public function show($orderId)
    {
        $order = $this->baseQuery->where('orderId', $orderId)->first();
        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认订单号'], 400);
        }
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray());
    }

    public function cancel(Request $request)
    {
        $items = $request->json('orderIds');

        if (count($items) == 0 || !$items) {
            return response()->json(['message' => '订单号必须填写'], 400);
        }

        $items = collect($items);
        $res = null;

        DB::transaction(function () use ($items, &$res) {
            try {
                $res = ['message' => '取消成功'];

                $orderIds = $items->filter(function ($value, $key) {
                    return starts_with($value, OutboundOrder::getOrderIdPrefix()) || starts_with($value, DirectOrder::getOrderIdPrefix());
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
                        $order->delete();
                        $res["orderIds"][] = $order->orderId;
                    }
                }
            } catch (\Exception $ex) {
                throw new LogicException('取消失败，请检查订单号');
            }
        });

        return response()->json($res, 200);
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');

        $shippingChannel = ShippingChannel::get($request->json('shipping_channel_key'));

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
        }

        if (!$shippingChannel->canUseChannel("outbound_order", \Auth::user()->id)) {
            throw new LogicException($request->json('shipping_channel_key') . '渠道不可用 请选择其他渠道');
        }

        $orderData = $request->only(['ref_no', 'is_package', 'shop_name', 'shipping_channel_key', 'remark']);
        $warehouseId = $request->input('warehouse_id');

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
            throw new LogicException('国家代码不正确，请输入两位国家代码');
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

        DB::transaction(function () use ($orderData, $items, $addressData, $warehouseId, &$res) {
            try {
                $order = new OutboundOrder(array_merge($orderData, ['warehouse_id' => $warehouseId]));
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
            } catch (\Exception $ex) {
                throw new LogicException('创建失败');
            }
        });

        return response()->json($res, 200);
    }


    public function dierctOrder(Request $request)
    {
        if (!Auth::user()->can_use_direct_order) {
            throw new LogicException('未开通虚拟仓业务');
        }

        $warehouseId = $request->json('warehouse_id');
        $addressData = $request->json('consigneeAddress');
        $shippingChannelkey = $request->json('shipping_channel_key');
        $weight = $request->json('weight');

        if (!$weight && in_array($shippingChannelkey, DirectOrder::mixChannelKeys())) {
            return response()->json(['message' => 'weight required.'], 400);
        }

        if (!$warehouseId) {
            return response()->json(['message' => 'warehouse_id required.'], 400);
        }

        $channels =  ShippingChannel::channelsByKeys(DirectOrder::channelKeys())->map(function ($channel) {
            $obj = $channel->toArray();
            $obj['errors'] = [];
            return $obj;
        });

        $status = 0;

        foreach ($channels as $channel) {
            if ($channel['key'] == $shippingChannelkey) {
                $status = 1;
            }
        }

        $shippingChannel = ShippingChannel::get($shippingChannelkey);

        if ($shippingChannel->getAttribute('disabled') == 'true' || $status == 0) {
            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
        }

        $skuInfo = $request->json('sku_info');
        if (strlen($skuInfo) > 30) {
            return response()->json(['message' => 'SKU信息长度不能大于30'], 400);
        }

        if (!$addressData) {
            throw new LogicException('未填写收件人信息');
        }

        if (!isset($addressData['contact_name'])) {
            throw new LogicException('未填写收件人名称');
        }

        if (!isset($addressData['postal_code'])) {
            throw new LogicException('未填写收件人邮编');
        }

        if (!isset($addressData['country'])) {
            throw new LogicException('未填写收件人国家');
        }

        $countries = config('countries');

        if (!isset($countries[$addressData['country']])) {
            throw new LogicException('国家代码不正确，请输入两位国家代码');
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

        if ($warehouseId == 'auto') {
            $warehouseId = $shippingChannel->getWarehouseId($addressData['postal_code'], $addressData['country']);
        }

        $orderData = [
            'ref_no' => $request->json('ref_no'),
            'shop_name' => $request->json('shop_name'),
            'shipping_channel_key' => $shippingChannelkey,
            'remark' => $request->json('remark'),
            'sku_info' => $request->json('sku_info'),
            'warehouse_id' => $warehouseId,
            'weight' => $weight,
        ];

        $res = null;

        DB::transaction(function () use ($orderData, $addressData, &$res) {
            try {
                $order = new DirectOrder($orderData);
                $order->user_id = Auth::user()->id;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                $order->runEvent('confirm');

                $res = [
                    "orderId" => $order->orderId,
                    'lable_image_url' => $order->label_image_url,
                    'tracking_no' => $order->tracking_no
                ];
            } catch (\Exception $ex) {
                Helper::custom_logs('direct_order', $ex->getLine() . ' :' . $ex->getMessage());
                throw new LogicException('创建失败:' . $ex->getMessage(), 400);
            }
        });

        return response()->json($res, 200);
    }

    /**
     * 出口易创建出库订单
     * @param Request $request
     *
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     */
    public function createOutBoundOrder(Request $request)
    {
        $shipment = $request->json('Shipment');
        $items = $request->json('Packs');

        $shippingChannel = ShippingChannel::get($shipment['Rule']);

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
        }

        $orderData['shipping_channel_key'] = $shipment['Rule'];

        if (!isset($shipment['To'])) {
            throw new LogicException('未填写收件人信息');
        }

        $shipTo = $shipment['To'];
        if (!isset($shipTo['Name'])) {
            throw new LogicException('未填写收件人名称');
        }

        if (!isset($shipTo['Address']['Country']['Code'])) {
            throw new LogicException('未填写收件人国家');
        }

        $countries = config('countries');
        if (!isset($countries[$shipTo['Address']['Country']['Code']])) {
            throw new LogicException('国家代码不正确，请输入两位国家代码');
        }

        if (!isset($shipTo['Address']['City'])) {
            throw new LogicException('未填写收件人城市');
        }

        if (!isset($shipTo['Address']['Province'])) {
            throw new LogicException('未填写收件人州');
        }

        if (!isset($shipTo['Address']['Street1'])) {
            throw new LogicException('未填写收件人地址1');
        }

        if (!isset($shipTo['Address']['Postcode'])) {
            throw new LogicException('未填写收件人邮编');
        }

        $addressData = [
            'contact_name' => $shipTo['Name'],
            'phone' => $shipTo['Phone'],
            'country' => $shipTo['Address']['Country']['Code'],
            'state' => $shipTo['Address']['Province'],
            'city' => $shipTo['Address']['City'],
            'street1' => $shipTo['Address']['Street1'],
            'street2' => $shipTo['Address']['Street2'],
            'postal_code' => $shipTo['Address']['Postcode'],
        ];

        if (!$items) {
            throw new LogicException('未填写订单货物信息');
        }

        $res = null;
        $items = $items[0];


        DB::transaction(function () use ($orderData, $items, $addressData, &$res) {
            try {
                $order = new OutboundOrder($orderData);
                $order->user_id = Auth::user()->id;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items['Contents'] as $item) {
                    if (!isset($item['Sku']['Number'])) {
                        throw new LogicException('请填写商品SKU');
                    }

                    $sku = $item['Sku']['Number'];

                    $commodity = Auth::user()->commodities->where('SKU', $sku)->first();

                    if (is_null($commodity)) {
                        throw new LogicException('SKU为 ' . $sku . ' 的商品不存在 请核对');
                    }

                    if (!isset($item['Quantity'])) {
                        throw new LogicException('请填写商品数量');
                    }

                    $count = $item['Quantity'];

                    if ($count < 1) {
                        throw new LogicException('商品数量必须大于0');
                    }

                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $commodity->id;
                    $orderItem->count = $count;
                    $order->items()->save($orderItem);
                }

                $order->runEvent('confirm');
                $res = ["orderId" => $order->orderId, 'lable_image_url' => $order->label_image_url];
            } catch (\Exception $ex) {
                throw new LogicException($ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }

    public function getTrackStatus(Request $request)
    {
        $shippingChannelkey  = $request->json('shipping_channel_key');
        $trackId = $request->json('track_id');

        $uspsChannelkeys = ['ZIPTO_PS', 'ZIPTO_LTWT', 'ZIPTO_EXP_PLUS', 'ZIPTO_EXP', 'USPS_PM'];
        $dhlChannelKeys = ['DHL_EC_Expedited', 'DHL_EC_Expedited_Max'];
        if (in_array($shippingChannelkey, $uspsChannelkeys)) {
            $order = OutboundOrder::where('tracking_no', $trackId)->first();
            if (!$order) {
                throw new LogicException('订单不存在');
            }
            if ($order->tracking_no) {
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
                    $res =  (array) $xml->TrackInfo->TrackDetail;
                }
                $summary = (array) $xml->TrackInfo->TrackSummary;
                if (isset($summary[0])) {
                    array_unshift($res, $summary[0]);
                }
                $res = array_reverse($res);
                $data['delivery_description'] = $res[0];
                $data['delivery_status'] = $order->delivery_info;
                return response()->json($data, 200);
            }
        }

        if (in_array($shippingChannelkey, $dhlChannelKeys)) {
            $order = OutboundOrder::where('tracking_no', $trackId)->first();
            if (!$order) {
                throw new LogicException('订单不存在');
            }
            $tokenCacheKey = 'dhl_access_token';
            if (Cache::has($tokenCacheKey)) {
                $accesstoken =  Cache::get($tokenCacheKey);
            } else {
                $tokenResponse = static::getAccessTokenFromApiServer();

                $accesstoken = $tokenResponse['data']['access_token'];
                $expires_in = $tokenResponse['data']['expires_in'];

                Cache::put($tokenCacheKey, $accesstoken, $expires_in / 60);
            }

            $params = [
                'number' => $order->tracking_no,
                'access_token' => $accesstoken,
                'client_id' => static::CLIENT_ID
            ];

            $url = static::ENDPOINTS['get_tack'] . '?' . http_build_query($params);

            $res = Helper::curl($url);
            $res = json_decode($res, true);

            if (isset($res['data'])) {
                $events = $res['data']['mailItems'][0]['events'][0];
                $data['delivery_description'] = $events['description'] . " " . $events['date'] . " " . $events['time'];
                $data['delivery_status'] = $order->delivery_info;
                return response()->json($data, 200);
            }
        }

        throw new LogicException('渠道不可用 请选择其他渠道');
    }

    public static function getAccessTokenFromApiServer()
    {
        $params = [
            'username' => static::USERNAME,
            'password' => static::PASSWORD
        ];

        $url = static::ENDPOINTS['get_token'] . '?' . http_build_query($params);

        return json_decode(file_get_contents($url), true);
    }
}
