<?php

namespace App\Services\Notify;

use App\Helper;
use App\MessageHelper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\SnowflakeService;

class TikTokNotify extends NotifyServer
{
    protected static string $authExpirationError = '【TikTok-店铺授权过期提醒】';
    protected static string $authExpirationReminder = '【TikTok-店铺授权即将到期提醒】';
    protected static string $refreshTokenRequestFail = '【TikTok-刷新店铺token失败】';
    protected static string $getOrderListRequestFail = '【TikTok-拉取订单失败】';
    protected static string $getOrderDetailRequestFail = '【TikTok-拉取订单详情失败】';
    protected static string $getPackageShippingDocumentFail = '【TikTok-拉取包裹物流单失败】';
    protected static string $confirmBulkOrderFail = '【TikTok-平台自提（上传）订单确认失败】';
    protected static string $confirmOrderFail = '【TikTok-一件代发订单确认失败】';
    protected static string $markPackageAsShippedFail = '【TikTok-标记包裹为已发货失败】';
    protected static string $packageFulfillmentInformationFeedbackFail = '【TikTok-包裹履约信息反馈失败】';
    protected static string $searchProductsFail = '【TikTok-搜索商品失败】';
    protected static string $getTokenFail = '【TikTok-获取token失败】';
    protected static string $getShopFail = '【TikTok-获取店铺信息失败】';
    protected static string $orderExceptionNotify = '【TikTok-订单异常通知】';
    protected static string $commonErrorNotify = '【TikTok-店铺通用错误通知】';


    /**
     * @desc 店铺授权过期提醒
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopAuthExpirationReminder(ThirdPartyShopInfo $shopInfo, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '授权到期时间：' . date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in);
        $msg = self::$authExpirationError . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveAuthExpirationError($msg, $level);
        MessageHelper::sendMessageToUser('tk_shop_auth_expiration_reminder', $shopInfo->user_id, [
            'shop_id'                 => $shopInfo->shop_id,
            'shop_name'               => $shopInfo->shop_name,
            'refresh_token_expire_in' => date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in),
        ]);
    }


    /**
     * @desc 保存店铺授权过期提醒日志
     *
     * @param  string  $content
     * @param  string  $level
     */
    public static function saveAuthExpirationError(string $content, string $level): void
    {
        Helper::writeLog('tiktok-shop-auth-expiration-reminder', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc 店铺授权快到期提醒
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopBeforeAuthExpirationReminder(ThirdPartyShopInfo $shopInfo, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '授权到期时间：' . date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in);

        $msg = self::$authExpirationReminder . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveBeforeAuthExpirationWarn($msg, $level);
        MessageHelper::sendMessageToUser('tk_shop_before_auth_expiration_reminder', $shopInfo->user_id, [
            'shop_id'                 => $shopInfo->shop_id,
            'shop_name'               => $shopInfo->shop_name,
            'refresh_token_expire_in' => date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in),
        ]);
    }


    /**
     * @desc 保存店铺授权快到期提醒日志
     *
     * @param  string  $content
     * @param  string  $level
     */
    public static function saveBeforeAuthExpirationWarn(string $content, string $level): void
    {
        Helper::writeLog('tiktok-shop-before-auth-expiration-reminder', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk标记包裹为已发货失败通知
     *
     * @param  string              $requestType
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkRequestFailNotify(string $requestType, ThirdPartyShopInfo $shopInfo, string $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . $message . "\n";

        $con = self::convertToCamelCaseWithFail($requestType);
        $msg = self::$$con . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
    }


    /**
     * @desc tk店铺授权认证失败通知
     *
     * @param  string  $requestType
     * @param  string  $message
     * @param  string  $level
     *
     * @return void
     */
    public static function tkShopAuthFailNotify(string $requestType, string $message, string $level): void
    {
        $content = '错误信息：' . $message . "\n";
        $con = self::convertToCamelCaseWithFail($requestType);
        $msg = self::$$con . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
    }


    /**
     * @desc 转换为驼峰命名
     *
     * @param  string  $request
     *
     * @return string
     */
    private static function convertToCamelCaseWithFail(string $request): string
    {
        $parts = explode('-', $request);
        $camelCase = array_shift($parts);
        $camelCase .= implode('', array_map('ucfirst', $parts));

        return $camelCase . 'Fail';
    }


    /**
     * @desc tk平台自提（上传）订单确认失败通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopConfirmBulkOrderFail(ThirdPartyShopInfo $shopInfo, string $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . $message . "\n";
        $msg = self::$confirmBulkOrderFail . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveConfirmBulkOrderFail($msg, $level);
    }


    /**
     * @desc 保存平台自提（上传）订单确认失败日志
     *
     * @param  string  $content
     * @param          $level
     *
     * @return void
     */
    public static function saveConfirmBulkOrderFail(string $content, $level): void
    {
        Helper::writeLog('tiktok-shop-confirm-bulk-order-fail', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk一件代发订单确认失败通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopConfirmOrderFail(ThirdPartyShopInfo $shopInfo, string $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . $message . "\n";
        $msg = self::$confirmOrderFail . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveConfirmOrderFail($msg, $level);
    }


    /**
     * @desc 保存一件代发订单确认失败日志
     *
     * @param  string  $content
     * @param          $level
     *
     * @return void
     */
    public static function saveConfirmOrderFail(string $content, $level): void
    {
        Helper::writeLog('tiktok-shop-confirm-order-fail', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk订单被标记异常通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopOrderExceptionNotify(ThirdPartyShopInfo $shopInfo, string $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . $message . "\n";
        $msg = self::$orderExceptionNotify . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveOrderExceptionNotify($msg, $level);
    }


    /**
     * @desc 保存tk订单被标记异常日志
     *
     * @param  string  $content
     * @param          $level
     *
     * @return void
     */
    public static function saveOrderExceptionNotify(string $content, $level): void
    {
        Helper::writeLog('tiktok-shop-order-exception-notify', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk通用异常通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkShopCommonErrorNotify(ThirdPartyShopInfo $shopInfo, string $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . $message . "\n";
        $msg = self::$commonErrorNotify . "\n" .
            '日志id：' . SnowflakeService::getInstance()->getRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveCommonErrorNotify($msg, $level);
    }


    /**
     * @desc 保存tk通用异常日志
     *
     * @param  string  $content
     * @param          $level
     *
     * @return void
     */
    public static function saveCommonErrorNotify(string $content, $level): void
    {
        Helper::writeLog('tiktok-shop-common-error-notify', [
            'append'  => ['push_id' => SnowflakeService::getInstance()->getRequestId()],
            'content' => $content,
        ], $level);
    }
}
