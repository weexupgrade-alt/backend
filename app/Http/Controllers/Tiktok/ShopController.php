<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Traits\ResponseJSON;
use App\Http\Requests\Tiktok\ShopAuthRequest;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\ThirdpartyLogicServices\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\TikTok\Http\TikTokHttp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class ShopController extends TiktokController
{
    use ResponseJSON;
    use TikTokHttp;

    /**
     * 店铺列表
     *
     * @return JsonResponse
     */
    public function shopList(): JsonResponse
    {
        $shopList = ThirdPartyShopInfo::where('user_id', Auth::id())->get();
        return $this->response([
            'data' => $shopList,
        ]);
    }


    /**
     * 授权店铺
     *
     * @param  ShopAuthRequest  $request
     *
     * @return JsonResponse
     * @throws Throwable
     */
    public function authShop(ShopAuthRequest $request): JsonResponse
    {
        $userId = Auth::id();
        $code = $request->input('code');
        $append = ['user_id' => $userId, 'code' => $code];

        try {
            $authShop = TikTokHttp::authShopRequest('get-token', ['auth_code' => $code], [], $append, Feishu::LEVEL_WARN);
            if (!$authShop['success']) {
                throw new TiktokException(TiktokException::SHOP_AUTH_FAIL['msg'] . ':' . $authShop['msg'], TiktokException::SHOP_AUTH_FAIL['code']);
            }

            $accessToken = $authShop['data']['access_token'] ?? throw new TiktokException(TiktokException::NO_AUTH_ACCESS_TOKEN['msg'], TiktokException::NO_AUTH_ACCESS_TOKEN['code']);

            $getShopRes = TikTokHttp::authShopRequest('get-shop', [], [], $append, Feishu::LEVEL_WARN, $accessToken);
            if (!$getShopRes['success']) {
                throw new TiktokException(TiktokException::GET_SHOP_FAIL['msg'] . ':' . $getShopRes['msg'], TiktokException::GET_SHOP_FAIL['code']);
            }

            $shopInfoData = collect($getShopRes['data']['shops'])->filter(fn ($item) => strtoupper($item['region']) == 'US');
            if ($shopInfoData->isEmpty()) {
                throw new TiktokException(TiktokException::NO_SHOP['msg'], TiktokException::NO_SHOP['code']);
            }
            if ($shopInfoData->count() > 1) {
                throw new TiktokException(TiktokException::MORE_THAN_ONE_SHOP['msg'], TiktokException::MORE_THAN_ONE_SHOP['code']);
            }

            $userTypeMap = ['SELLER', 'CREATOR', 'PARTNER'];
            DB::beginTransaction();
            $shopInfo = ThirdPartyShopInfo::updateOrCreate(
                ['shop_id' => $shopInfoData->first()['id'], 'user_id' => $userId],
                [
                    'user_id'                 => $userId,
                    'shop_id'                 => $shopInfoData->first()['id'],
                    'shop_name'               => $shopInfoData->first()['name'],
                    'tk_shop_cipher'          => $shopInfoData->first()['cipher'],
                    'tk_shop_code'            => $shopInfoData->first()['code'],
                    'platform'                => 'TIKTOK',
                    'tk_user_type'            => $userTypeMap[$authShop['data']['user_type']] ?? 'SELLER',
                    'shop_access_token'       => $authShop['data']['access_token'],
                    'shop_refresh_token'      => $authShop['data']['refresh_token'],
                    'access_token_expire_in'  => $authShop['data']['access_token_expire_in'],
                    'refresh_token_expire_in' => $authShop['data']['refresh_token_expire_in'],
                    'tk_open_id'              => $authShop['data']['open_id'] ?? '',
                    'tk_seller_base_region'   => $authShop['data']['seller_base_region'] ?? '',
                    'tk_seller_name'          => $authShop['data']['seller_name'] ?? '',
                    'tk_granted_scopes'       => $authShop['data']['granted_scopes'] ?? [],
                ],
            );

            // 判断是不是二次授权
            $tkPullOrderUserConfig = TkPullOrderUserConfig::where('third_party_shop_info_id', $shopInfo->id)->where('user_id', $userId)->exists();
            TkPullOrderUserConfig::updateOrCreate(
                ['third_party_shop_info_id' => $shopInfo->id, 'user_id' => $userId],
                array_merge(
                    ['enable' => true],
                    ($tkPullOrderUserConfig
                        ? []
                        : [
                            'interval_time'        => config('tiktok.env') !== 'production' ? config('tiktok.test.interval_time') : config('tiktok.prod.interval_time'),
                            'interval_time_unit'   => config('tiktok.env') !== 'production' ? config('tiktok.test.interval_time_unit') : config('tiktok.prod.interval_time_unit'),
                            'pull_time_start'      => 0,
                            'pull_time_end'        => 0,
                            'next_pull_time_start' => 0,
                            'enable'               => true,
                        ])
                )
            );
            DB::commit();
        } catch (Throwable $th) {
            DB::rollBack();
            return response()->json([
                'message' => $th->getMessage(),
                'code'    => $th->getCode(),
            ], 422);
        }
        return $this->response();
    }
}
