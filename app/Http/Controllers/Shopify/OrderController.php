<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Services\ShopifyService;
use App\Http\Requests\ShopifyOrderRequest;
use App\OutboundOrder;
use App\OrderAddress;
use App\OrderItem;
use DB;

class OrderController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        $shopifyClient = new ShopifyService($user);

        $orders = $shopifyClient->getOrders();

        return $this->response($orders);
    }

    public function sync(ShopifyOrderRequest $request)
    {
        $user = \Auth::user();
        foreach ($request->all() as $originOrderData) {
            $isAllSkuExist = true;
            $total_weight = 0;
            foreach ($originOrderData['items'] as $orderItem) {
                $commodity = Commodity::where('shopify_id', $orderItem['shopifyId'])->where('user_id', $user->id)->first();
                if (!$commodity) {
                    //有商品不存在
                    $isAllSkuExist = false;
                    break;
                }

                $total_weight = $total_weight + $commodity->weight;
            }

            if ($isAllSkuExist) {
                //订单是否已经同步过了？
                $oldOrder = OutboundOrder::where('shopify_order_id', $originOrderData['shopifyOrderId'])->first();
                if ($oldOrder) {
                    continue;
                }

                //weight > 0.45kg to ZIPTO_EXP_PLUS , weight < 0.45kg ZIPTO_EXP
                if ($total_weight > 450) {
                    $shipping_channel_key = 'ZIPTO_EXP_PLUS';
                } else {
                    $shipping_channel_key = 'ZIPTO_EXP';
                }

                DB::transaction(function () use ($originOrderData, $user, $shipping_channel_key) {
                    $orderData = [
                        'shipping_channel_key' => $shipping_channel_key,
                        'shopify_order_id' => $originOrderData['shopifyOrderId'],
                    ];
                    $order = new OutboundOrder($orderData);
                    $order->user_id = $user->id;
                    $order->save();
                    $address = new OrderAddress($originOrderData['consigneeAddress']);
                    $order->shipTo()->save($address);

                    foreach ($originOrderData['items'] as $orderItem) {
                        $commodity = Commodity::where('shopify_id', $orderItem['shopifyId'])->where('user_id', $user->id)->first();

                        $item = new OrderItem();
                        $item->commodity_id = $commodity->id;
                        $item->count = $orderItem['count'];

                        $order->items()->save($item);
                    }
                });
            }
        }

        return $this->response([]);
    }

    public function updateFulfillmentStatus()
    {
        $updateInfo = [
            'fulfillment_status' => 'shipped',
        ];

        $shopify->Order($orderID)->put($updateInfo);
    }
}
