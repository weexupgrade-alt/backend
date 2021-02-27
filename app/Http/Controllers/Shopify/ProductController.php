<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;

class ProductController extends Controller
{
    public function index()
    {
        $config = [
            'ShopUrl' => 'zipto-stage.myshopify.com',
            'AccessToken' => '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',
        ];

        $shopify = ShopifySDK::config($config);

        $products = $shopify->Product->get();

        return $this->response($products);
    }
}
