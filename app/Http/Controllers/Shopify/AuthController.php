<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShopifyBindRequest;
use PHPShopify\ShopifySDK;
use App\ShopifyToken;

class AuthController extends Controller
{
    public function autoLogin(ShopifyBindRequest $request)
    {
        $shopifyToken = ShopifyToken::where('shop_url', $request->shop_url)
            ->where('access_token', $request->access_token)
            ->first();

        if ($shopifyToken) {
            $token = auth()->login($shopifyToken->user);

            return $this->response([
                'user_id' => $shopifyToken->user_id,
                'token' => $token,
            ]);
        } else {
            return $this->response([], '请登录', 401);
        }
    }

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

    public function tokenList()
    {
        $user = \Auth::user();
        $tokens = ShopifyToken::where('user_id', $user->id)
            ->get()
            ->map(function ($token) {
                return [
                    'user_id' => $token->user_id,
                    'shop_url' => $token->shop_url,
                    'access_token' => $token->access_token,
                ];
            });

        return $this->response($tokens);
    }
}
