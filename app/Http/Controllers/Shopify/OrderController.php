<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Http\Requests\ShopifySkuRequest;

class OrderController extends Controller
{
    public function index()
    {
        $user = \Auth::user();
        $token = ShopifyToken::where('user_id', $user->id)->first();

        if (!$token) {
            return $this->response([], '尚未绑定 Shopify', 400);
        }

        $config = [
            'ShopUrl' => $token['shop_url'],
            'AccessToken' => $token['access_token'],
        ];

        $shopify = ShopifySDK::config($config);

        $orders = $shopify->Order->get([
            'status' => 'open',
            //todo paid
            'financial_status' => 'any',

            //unfulfilled or unshipped
            'financial_status' => 'any',

            'created_at_min' => '2021-02-01T16:15:47-04:00',
        ]);

        return $this->response($orders);
    }

    public function sync(ShopifySkuRequest $request)
    {
    }
}
