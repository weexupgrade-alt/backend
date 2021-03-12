<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;
use App\Commodity;
use App\Http\Requests\ShopifySkuRequest;
use App\Services\ShopifyService;

class ProductController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        $shopifyClient = new ShopifyService($user);

        $products = $shopifyClient->getProducts();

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
