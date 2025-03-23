<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Traits\ResponseJSON;
use App\Models\Tiktok\ThirdPartyShopInfo;
use Illuminate\Http\JsonResponse;

class ShopController extends TiktokController
{
    use ResponseJSON;

    /**
     * 店铺列表
     * @return JsonResponse
     */
    public function shopList(): JsonResponse
    {
        $shopList = ThirdPartyShopInfo::where('user_id', Auth()->user()->id)->get();
        return $this->response([
            'data' => $shopList,
        ]);
    }
}