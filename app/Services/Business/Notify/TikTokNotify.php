<?php

namespace App\Services\Business\Notify;

use App\Helper;
use App\MessageHelper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use App\Services\Internal\Notify\Feishu;

class TikTokNotify extends NotifyServer
{
    protected static string $authExpirationError = '【TikTok-店铺授权过期提醒】';
    protected static string $authExpirationReminder = '【TikTok-店铺授权即将到期提醒】';
    protected static string $refreshTokenFail = '【TikTok-刷新店铺token失败】';
    protected static string $getOrderListFail = '【TikTok-拉取订单失败】';
    protected static string $getOrderDetailFail = '【TikTok-拉取订单详情失败】';
    protected static string $getWarehouseListFail = '【TikTok-获取仓库列表失败】';
    protected static string $getPackageShippingDocumentFail = '【TikTok-拉取包裹物流label失败】';
    protected static string $confirmBulkOrderFail = '【TikTok-平台自提（上传）订单确认失败】';
    protected static string $confirmOrderFail = '【TikTok-一件代发订单确认失败】';
    protected static string $markPackageAsShippedFail = '【TikTok-标记包裹为已发货失败】';
    protected static string $packageFulfillmentInformationFeedbackFail = '【TikTok-包裹履约信息反馈失败】';
    protected static string $searchProductsFail = '【TikTok-搜索商品失败】';
    protected static string $getTokenFail = '【TikTok-获取token失败】';
    protected static string $getShopFail = '【TikTok-获取店铺信息失败】';
    protected static string $orderExceptionNotify = '【TikTok-一件代发订单异常通知】';
    protected static string $bulkOrderExceptionNotify = '【TikTok-平台自提（上传）订单异常通知】';
    protected static string $commonErrorNotify = '【TikTok-店铺通用错误通知】';
    protected static string $shipByTkSplitOrder = '【TikTok-平台自提（上传）拆单-订单分发失败】';
    protected static string $shipByTkCombineOrder = '【TikTok-平台自提（上传）合单-订单分发失败】';
    protected static string $shipByTkNormalOrder = '【TikTok-平台自提（上传）普通订单-订单分发失败】';
    protected static string $shipBySellerNormalOrder = '【TikTok-一件代发普通单-订单分发失败】';
    protected static string $adminDeleteNotify = '【TikTok-管理员删除订单通知】';
    protected static string $cancelOrderFail = '【TikTok-取消一件代发订单失败】';
    protected static string $cancelBulkOrderFail = '【TikTok-取消平台自提（上传）订单失败】';
    protected static string $requestCancelOrderFail = '【TikTok-至美通请求取消一件代发订单失败】';
    protected static string $requestCancelBulkOrderFail = '【TikTok-至美通请求取消平台自提（上传）订单失败】';
    protected static string $adminCancelBulkOrderFail = '【TikTok-管理员删除平台自提（上传）订单失败】';
    protected static string $adminCancelOrderFail = '【TikTok-管理员删除一件代发订单失败】';
    protected static string $bulkOrderChangeNotify = '【TikTok-平台自提（上传）订单变更通知】';
    protected static string $orderChangeNotify = '【TikTok-一件代发订单变更通知】';
    protected static string $cancellationNotify = '【TikTok-订单删除通知】';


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
        $logId = TikTokTools::makeUniqueRequestId();
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '授权到期时间：' . date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in);
        $msg = self::$authExpirationError . "\n" .
            '日志id：' . $logId . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveAuthExpirationError($logId, $msg, $level);
        MessageHelper::sendMessageToUser('tk_shop_auth_expiration_reminder', $shopInfo->user_id, [
            'shop_id'                 => $shopInfo->shop_id,
            'shop_name'               => $shopInfo->shop_name,
            'refresh_token_expire_in' => date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in),
        ]);
    }


    /**
     * @desc 保存店铺授权过期提醒日志
     *
     * @param  string  $logId
     * @param  string  $content
     * @param  string  $level
     */
    public static function saveAuthExpirationError(string $logId, string $content, string $level): void
    {
        Helper::writeLog('tiktok-shop-auth-expiration-reminder', [
            'append'  => ['push_id' => $logId],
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
        $logId = TikTokTools::makeUniqueRequestId();
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '授权到期时间：' . date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in);
        $msg = self::$authExpirationReminder . "\n" .
            '日志id：' . $logId . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveBeforeAuthExpirationWarn($logId, $msg, $level);
        MessageHelper::sendMessageToUser('tk_shop_before_auth_expiration_reminder', $shopInfo->user_id, [
            'shop_id'                 => $shopInfo->shop_id,
            'shop_name'               => $shopInfo->shop_name,
            'refresh_token_expire_in' => date('Y-m-d H:i:s', $shopInfo->refresh_token_expire_in),
        ]);
    }


    /**
     * @desc 保存店铺授权快到期提醒日志
     *
     * @param  string  $logId
     * @param  string  $content
     * @param  string  $level
     */
    public static function saveBeforeAuthExpirationWarn(string $logId, string $content, string $level): void
    {
        Helper::writeLog('tiktok-shop-before-auth-expiration-reminder', [
            'append'  => ['push_id' => $logId],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk请求失败通知
     *
     * @param  string              $requestType
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  array               $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkRequestFailNotify(string $requestType, ThirdPartyShopInfo $shopInfo, array $message, string $level): void
    {
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

        $con = self::convertToCamelCaseWithFail($requestType);
        $msg = self::$$con . "\n" .
            '日志id：' . $message['request_id'] . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
    }


    /**
     * @desc tk店铺授权认证失败通知
     *
     * @param  string  $requestType
     * @param  array   $message
     * @param  string  $level
     *
     * @return void
     */
    public static function tkShopAuthFailNotify(string $requestType, array $message, string $level): void
    {
        $content = '错误信息：' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        $con = self::convertToCamelCaseWithFail($requestType);
        $msg = self::$$con . "\n" .
            '日志id：' . $message['request_id'] . "\n" .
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
     * @desc tk取消订单通知
     *
     * @param  string  $message
     * @param  string  $level
     *
     * @return void
     */
    public static function tkOrderCancellationNotify(string $message, string $level): void
    {
        $content = '通知信息：' . $message . "\n";
        $msg = self::$cancellationNotify . "\n" .
            '日志id：' . TikTokTools::makeUniqueRequestId() . "\n" .
            '通知内容：' . "\n" .
            $content;

        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
    }

    /**
     * @desc tk分发订单失败通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $dispatchType
     * @param  array               $message
     * @param  string              $level
     *
     * @return void
     */
    public static function dispatchOrderFail(ThirdPartyShopInfo $shopInfo, string $dispatchType, array $message, string $level): void
    {
        $logId = TikTokTools::makeUniqueRequestId();
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        $msg = self::$$dispatchType . "\n" .
            '日志id：' . $logId . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveDispatchOrderJobFail($logId, $msg, $dispatchType, $level);
    }

    /**
     * @desc 保存分发订单失败日志
     * @param  string  $logId
     * @param  string  $content
     * @param  string  $jobType
     * @param          $level
     *
     * @return void
     */
    public static function saveDispatchOrderJobFail(string $logId, string $content, string $jobType, $level): void
    {
        Helper::writeLog('tiktok-shop-dispatch-order-fail', [
            'append'  => [
                'push_id'  => $logId,
                'job_type' => $jobType
            ],
            'content' => $content,
        ], $level);
    }


    /**
     * @desc tk平台订单异步任务失败通知
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $jobType
     * @param  array               $message
     * @param  string              $level
     *
     * @return void
     */
    public static function tkOrderJobNotify(ThirdPartyShopInfo $shopInfo, string $jobType, array $message, string $level): void
    {
        $logId = TikTokTools::makeUniqueRequestId();
        $content = '至美通用户id：' . $shopInfo->user_id . "\n" .
            'tiktok店铺id：' . $shopInfo->shop_id . "\n" .
            '店铺名称：' . $shopInfo->shop_name . "\n" .
            '错误信息：' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        $msg = self::$$jobType . "\n" .
            '日志id：' . $logId . "\n" .
            '通知内容：' . "\n" .
            $content;
        self::sendInfo($msg, [Feishu::TAG_TIKTOK], $level);
        self::saveOrderJobFail($logId, $msg, $jobType, $level);
    }


    /**
     * @desc 保存平订单异步任务失败日志
     *
     * @param  string  $logId
     * @param  string  $content
     * @param  string  $jobType
     * @param          $level
     *
     * @return void
     */
    public static function saveOrderJobFail(string $logId, string $content, string $jobType, $level): void
    {
        Helper::writeLog('tiktok-shop-order-job-fail', [
            'append'  => [
                'push_id'  => $logId,
                'job_type' => $jobType
            ],
            'content' => $content,
        ], $level);
    }
}
