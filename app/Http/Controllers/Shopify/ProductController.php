<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Http\Requests\ShopifySkuRequest;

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

    public function sync(ShopifySkuRequest $request)
    {
        $user = \Auth::user();

        foreach ($request->all() as $skuData) {
            $sku = Commodity::where('SKU', $skuData['SKU'])
                ->orWhere('shopify_id', $skuData['shopifyId'])
                ->where('user_id', $user->id)
                ->first();

            if (!$sku) {
                $sku = new Commodity();
            }

            $sku->user_id = $user->id;
            $sku->shopify_id = $skuData['shopifyId'];
            $sku->SKU = $skuData['SKU'];
            $sku->declareEnglishName = $skuData['declareEnglishName'];
            $sku->declareChineseName = $skuData['declareChineseName'];
            $sku->declareValue = $skuData['declareValue'];
            $sku->weight = $skuData['weight'];
            $sku->length = $skuData['length'];
            $sku->width = $skuData['width'];
            $sku->height = $skuData['height'];
            $sku->image = $skuData['image'];
            $sku->hsCode = $skuData['hsCode'];
            $sku->description = $skuData['description'];
            $sku->provenance = $skuData['provenance'];
            $sku->url = $skuData['url'];
            $sku->hasBattery = $skuData['hasBattery'];
            $sku->state = $skuData['state'];
            $sku->save();
        }

        return $this->response([]);
    }
}
