<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Traits\ResponseJSON;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Services\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use App\Services\TikTok\Http\TikTokHttp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

class ShopController extends TiktokController
{
    use ResponseJSON;
    use TikTokHttp;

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
    /**
     * @desc 绑定货主店铺
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function bindShopInfo(Request $request): JsonResponse
    {
        $userId = Auth()->user()->id;
        $code = $request->input('code');

        $append = ['user_id' => $userId];

        try {
            $getTokenRes = TikTokHttp::sendRequestWithoutShopInfo('get-token', ['auth_code' => $code ,'grant_type' => 'authorized_code'], $append);

            if ($getTokenRes['success'] !== true) {
                throw new LogicException($getTokenRes['msg'] ?? '请求TikTok失败');
            }

            $accessToken = $getTokenRes['data']['access_token'];
            $getShopRes = TikTokHttp::sendRequestWithoutShopInfo('get-shop', [], $append, $accessToken);

            if ($getShopRes['success'] !== true) {
                throw new LogicException($getShopRes['msg'] ?? '请求TikTok失败');
            }

            $shopInfoData = collect($getShopRes['data']['shops'])->filter(fn($item) => strtoupper($item['region']) == 'US');
            if (count($shopInfoData) !== 1) {
                throw new LogicException('货主店铺信息中包含多个US区域的店铺');
            }

            $userTypeMap = ['SELLER','CREATOR','PARTNER'];
            DB::beginTransaction();
            $shopInfo = ThirdPartyShopInfo::updateOrCreate(
                ['user_id' => $userId],
                [
                    'user_id' => $userId,
                    'shop_id' => $shopInfoData[0]['id'],
                    'shop_name' => $shopInfoData[0]['name'],
                    'tk_shop_cipher' => $shopInfoData[0]['cipher'],
                    'tk_shop_code' => $shopInfoData[0]['code'],
                    'platform' => 'TIKTOK',
                    'tk_user_type' => $userTypeMap[$getTokenRes['data']['user_type']] ?? 'SELLER',
                    'shop_access_token' => $getTokenRes['data']['access_token'],
                    'shop_refresh_token' => $getTokenRes['data']['refresh_token'],
                    'access_token_expire_in' => $getTokenRes['data']['access_token_expire_in'],
                    'refresh_token_expire_in' => $getTokenRes['data']['refresh_token_expire_in'],
                    'tk_open_id' => $getTokenRes['data']['open_id'],
                    'tk_seller_base_region' => $getTokenRes['data']['seller_base_region'],
                    'tk_seller_name' => $getTokenRes['data']['seller_name'],
                ],
            );
            TkPullOrderUserConfig::updateOrCreate(
                ['user_id' => $userId],
                [
                    'user_id' => $userId,
                    'third_party_shop_info_id' => $shopInfo->id,
                    'first_pull' => true,
                    'enable' => true,
                    'interval_time' => 1,
                    'interval_time_unit' => 'HOUR'
                ]
            );
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $message = "至美通用户id：${userId}绑定货主店铺失败" . PHP_EOL;
            $message .=  $th->getMessage() . PHP_EOL;
            $message .= $th->getTraceAsString();
            TikTokNotify::sendInfo($message, [Feishu::TAG_TIKTOK], Feishu::LEVEL_WARN);
            return $this->response([], $th->getMessage(), 422);
        }
        return $this->response();
    }
}
