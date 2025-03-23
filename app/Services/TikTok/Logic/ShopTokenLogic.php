<?php

namespace App\Services\TikTok\Logic;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use App\Services\TikTok\Exceptions\TiktokException;
use App\Services\TikTok\Tools\TikTokTools;

class ShopTokenLogic
{
    private static int $beforeTokenExpireTime = 60 * 60 * 2;             // 提前2小时刷新token
    private static int $beforeRefreshTokenExpireTime = 60 * 60 * 24 * 7; // 提前7天告知用户重新授权


    /**
     * @desc 检查token是否过期
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     *
     * @return array
     */
    public static function checkAndRefreshToken(ThirdPartyShopInfo $shopInfo): array
    {
        // 店铺授权已过期
        if (time() >= $shopInfo->refresh_token_expire_in) {
            // 授权已过期飞书 error 通知
            TikTokNotify::tkShopAuthExpirationReminder($shopInfo, Feishu::LEVEL_ERROR);
            // 关闭店铺拉取订单
            $shopInfo->tkPullOrderUserConfig()->update(['enable' => false]);

            return ['success' => false, 'msg' => TiktokException::AUTH_EXPIRED['msg']];
        }
        // 授权即将期前推送飞书 warn 通知
        if (time() >= $shopInfo->refresh_token_expire_in - self::$beforeRefreshTokenExpireTime) {
            TikTokNotify::tkShopBeforeAuthExpirationReminder($shopInfo, Feishu::LEVEL_WARN);
        }
        // token 过期或即将过期
        if (time() >= $shopInfo->access_token_expire_in - self::$beforeTokenExpireTime) {
            // 刷新token
            return TikTokTools::refreshToken($shopInfo);
        }

        return ['success' => true, 'msg' => 'success'];
    }
}
