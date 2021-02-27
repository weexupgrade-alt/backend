<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;

class ProductController extends Controller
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

        $products = $shopify->Product->get();

        return $this->response($products);
    }
}
