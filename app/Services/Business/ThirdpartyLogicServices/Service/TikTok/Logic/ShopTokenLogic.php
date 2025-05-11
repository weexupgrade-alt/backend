<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use App\Services\Internal\Notify\Feishu;

class ShopTokenLogic
{
    /**
     * @desc 检查token是否过期
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     *
     * @return array
     */
    public static function checkAndRefreshToken(ThirdPartyShopInfo $shopInfo): array
    {
        $beforeTokenExpireTime = config('tiktok.env') !== 'production' ? config('tiktok.test.before_token_expire_time') : config('tiktok.prod.before_token_expire_time');
        $beforeRefreshTokenExpireTime = config('tiktok.env') !== 'production' ? config('tiktok.test.before_refresh_token_expire_time') : config('tiktok.prod.before_refresh_token_expire_time');
        // 店铺授权已过期
        if (time() >= $shopInfo->refresh_token_expire_in) {
            // 授权已过期飞书 error 通知
            TikTokNotify::tkShopAuthExpirationReminder($shopInfo, Feishu::LEVEL_INFO);
            // 关闭店铺拉取订单
            $shopInfo->tkPullOrderUserConfig()->update(['enable' => false]);

            return ['success' => false, 'msg' => TiktokException::AUTH_EXPIRED['msg']];
        }
        // 授权即将期前推送飞书 warn 通知
        if (time() >= $shopInfo->refresh_token_expire_in - $beforeRefreshTokenExpireTime) {
            TikTokNotify::tkShopBeforeAuthExpirationReminder($shopInfo, Feishu::LEVEL_INFO);
        }
        // token 过期或即将过期
        if (time() >= $shopInfo->access_token_expire_in - $beforeTokenExpireTime) {
            // 刷新token
            return TikTokTools::refreshToken($shopInfo);
        }

        return ['success' => true, 'msg' => 'success'];
    }
}
