<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Services\ShopifyService;

class OrderController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        $shopifyClient = new ShopifyService($user);

        $orders = $shopifyClient->getOrders();

        return $this->response($orders);
    }

    public function sync(ShopifySkuRequest $request)
    {
    }

    public function updateFulfillmentStatus()
    {
        $updateInfo = [
            'fulfillment_status' => 'shipped',
        ];

        $shopify->Order($orderID)->put($updateInfo);
    }
}
