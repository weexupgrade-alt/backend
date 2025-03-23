<?php

namespace App\Services\TikTok\Logic;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderLog;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Services\Notify\Feishu;
use App\Services\TikTok\Exceptions\TiktokException;
use App\Services\TikTok\Http\TikTokHttp;
use Exception;
use Illuminate\Support\Collection;

class PullOrdersLogic
{
    public static array $withOutStatus = ['CANCELLED', 'IN_TRANSIT', 'DELIVERED', 'COMPLETED'];
    public static array $withFulfillmentType = ['FULFILLMENT_BY_SELLER'];

    /**
     * @desc  拉取tk订单
     *
     * @param  TkPullOrderUserConfig  $config
     * @param  array                  $pullTime
     * @param  TkPullOrderLog         $tkTkPullOrderLog
     *
     * @return void
     * @throws Exception
     */
    public static function pullOrders(TkPullOrderUserConfig $config, array $pullTime, TkPullOrderLog $tkTkPullOrderLog): void
    {
        $shopInfo = $config->thirdPartyShopInfo;
        // 检查并且根据情况刷新token
        $checkToken = ShopTokenLogic::checkAndRefreshToken($shopInfo);
        
        if (!$checkToken['success']) {
            // 不更新店铺拉取订单时间批次
            throw new TiktokException(TiktokException::TOKEN_EXPIRED['msg'] . ':' . $checkToken['msg'], TiktokException::TOKEN_EXPIRED['code']);
        }
        $pullResult = self::getOrders($shopInfo, $pullTime);
        
        if (!$pullResult['success']) {
            // 不更新店铺拉取订单时间批次
            throw new TiktokException(TiktokException::PULL_FAIL['msg'] . ':' . $pullResult['msg'], TiktokException::PULL_FAIL['code']);
        }
        // 拿到了订单列表
        $orders = $pullResult['orders'];

        if (empty($orders)) {
            return;
        }
        // 通过至美通仓库映射过滤订单
        $warehouseMap = $shopInfo->tk_warehouse_map;
        // 通过仓库映射过滤订单 && 过滤掉不需要的订单状态 && 过滤掉不需要的履约类型
        $tkOrderLists = collect($orders)->filter(function (array $order) use ($warehouseMap) {
            return array_key_exists($order['warehouse_id'], $warehouseMap) && !in_array($order['status'], self::$withOutStatus) && in_array($order['fulfillment_type'], self::$withFulfillmentType);
        });

        if ($tkOrderLists->isEmpty()) {
            return;
        }
        // 保存拉取的订单
        self::saveTkOrders($shopInfo, $tkOrderLists, $tkTkPullOrderLog);
    }


    /**
     * @desc   保存tk订单
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  Collection          $tkOrderLists
     * @param  TkPullOrderLog      $tkTkPullOrderLog
     *
     * @return void
     */
    public static function saveTkOrders(ThirdPartyShopInfo $shopInfo, Collection $tkOrderLists, TkPullOrderLog $tkTkPullOrderLog): void
    {
        $tkOrderLists->map(function (array $order) use ($shopInfo, $tkTkPullOrderLog) {
            return array_merge([
                'tk_order_id'              => $order['id'],                                                 #转换字段
                'buyer_user_id'            => $order['user_id'],                                            #转换字段
                'tk_warehouse_id'          => $order['warehouse_id'],                                       #转换字段
                'third_party_shop_info_id' => $shopInfo->id,                                                #额外字段
                'tk_pull_order_log_id'     => $tkTkPullOrderLog->id,                                        #额外字段
                'warehouse_code'           => $shopInfo->tk_warehouse_map[$order['warehouse_id']],          #额外字段
                'user_id'                  => $shopInfo->user_id,                                           #额外字段
                'state'                    => TkOriginalOrder::STATE_UNDISTRIBUTED                          #额外字段
            ], array_diff_key($order, array_flip(['id', 'user_id', 'warehouse_id'])));
            // 字段清洗 过滤掉原始请求中不需要的字段
        })->each(fn($order) => TKOriginalOrder::updateOrCreate(
            ['tk_order_id' => $order['tk_order_id']],
            $order
        ));
    }

    /**
     * @desc 递归拉取订单
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  array               $pullTime
     * @param  string              $nextPageToken
     *
     * @return array
     */
    public static function getOrders(ThirdPartyShopInfo $shopInfo, array $pullTime, string $nextPageToken = ''): array
    {
        static $orders = [];
        // 拉取订单
        $queryData = [
            'page_size'   => config('tiktok.common_url.get-order-list.page_size')
        ];

        if ($nextPageToken) {
            $queryData['page_token'] = $nextPageToken;
        }

        $postData = [
            // 'create_time_ge' => $pullTime['pull_time_start'],
            'create_time_ge' => 0,                              // TODO 暂时固定为0
            'create_time_lt' => $pullTime['pull_time_end'],
            // 'is_buyer_request_cancel' => true                // TODO 这个参数是干啥的过滤掉的是啥样的订单  Whether the buyer has initiated an order cancellation request.
        ];

        $append = [
            'pull_time' => $pullTime
        ];

        $orderLists = TikTokHttp::sendRequest('get-order-list', $shopInfo, $queryData, $postData, $append, Feishu::LEVEL_ERROR);

        if (!$orderLists['success']) {
            // 拉取订单失败
            return ['success' => false, 'orders' => $orders, 'msg' => '拉取订单失败:' . $orderLists['msg']];
        }

        if ($orderLists['data']['next_page_token']) {
            $orders = array_merge($orders, $orderLists['data']['orders']);
            self::getOrders($shopInfo, $pullTime, $orderLists['data']['next_page_token']);
        } else {
            !empty($orderLists['data']['orders']) && $orders = array_merge($orders, $orderLists['data']['orders']);
        }

        return ['success' => true, 'orders' => $orders, 'msg' => 'success'];
    }

    /**
     * @desc  依据tk订单号获取每个订单详情 && 更新订单信息
     *
     * @param  Collection  $orders
     *
     * @return array
     */
    public static function getOrderDetail(Collection $orders): array
    {
        /** @var ThirdPartyShopInfo $shopInfo */
        $shopInfo = $orders->first()->thirdPartyShopInfo;

        // 检查&&根据情况刷新token
        $checkToken = ShopTokenLogic::checkAndRefreshToken($shopInfo);
        if (!$checkToken['success']) {
            return ['success' => false, 'orders' => [], 'msg' => TiktokException::TOKEN_EXPIRED['msg'] . ':' . $checkToken['msg']];
        }

        $ids = $orders->pluck('tk_order_id')->implode(',');
        $queryData = [
            'ids'         => $ids
        ];

        $append = [
            'ids' => $ids
        ];

        $orderDetails = TikTokHttp::sendRequest('get-order-detail', $shopInfo, $queryData, [], $append, Feishu::LEVEL_ERROR);
        if (!$orderDetails['success']) {
            // 拉取订单失败
            return ['success' => false, 'orders' => [], 'msg' => '获取订单详情失败:' . $orderDetails['msg']];
        }

        // 更新订单信息
        collect($orderDetails['data']['orders'])->each(function (array $order) use ($shopInfo) {
            // 为了触发审计
            $tkOriginalOrder = TkOriginalOrder::where('tk_order_id', $order['id'])->get()->first();
            // 字段清洗
            $tkOrder = array_merge([
                'buyer_user_id'   => $order['user_id'],
                'tk_warehouse_id' => $order['warehouse_id'],
                'warehouse_code'  => $shopInfo->tk_warehouse_map[$order['warehouse_id']]
            ], array_diff_key($order, array_flip(['id', 'user_id', 'warehouse_id'])));

            $tkOriginalOrder->update($tkOrder);
        });

        return ['success' => true, 'orders' => $orderDetails['data']['orders'], 'msg' => 'success'];
    }
}
