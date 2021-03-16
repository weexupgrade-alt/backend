<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Services\ShopifyService;
use App\Http\Requests\ShopifyOrderRequest;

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
            foreach ($originOrderData['items'] as $orderItem) {
                $commodity = Commodity::where('shopify_id', $orderItem['shopifyId'])->where('user_id', $user->id)->first();
                if (!$commodity) {
                    //有商品不存在
                    $isAllSkuExist = false;
                    break;
                }
            }

            if ($isAllSkuExist) {
                $orderData = [
                    'shipping_channel_key' => 'ZIPTO_LTL_DELIVERY',
                ];

                DB::transaction(function () {
                    $order = new OutboundOrder($orderData);
                    $order->user_id = $userId;
                    $order->save();
                    $address = new OrderAddress($originOrderData['consigneeAddress']);
                    $order->shipTo()->save($address);

                    foreach ($originOrderData['items'] as $orderItem) {
                        $commodity = Commodity::where('shopify_id', $orderItem['shopifyId'])->where('user_id', $user->id)->first();

                        $orderItem = new OrderItem();
                        $orderItem->commodity_id = $commodity->id;
                        $orderItem->count = $orderItem['count'];

                        $order->items()->save($orderItem);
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
