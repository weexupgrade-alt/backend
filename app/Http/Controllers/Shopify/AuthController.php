<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShopifyBindRequest;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;

class AuthController extends Controller
{
    public function bind(ShopifyBindRequest $request)
    {
        $user = \Auth::user();

        $token = ShopifyToken::firstOrCreate([
            'user_id' => $user->id,
            'shop_url' => $request->shop_url,
            'access_token' => $request->access_token,
        ]);

        return $this->response($token);
    }

    public function unbind()
    {
        $user = \Auth::user();
        ShopifyToken::where('user_id', $user->id)->delete();

        return $this->response();
    }
}
