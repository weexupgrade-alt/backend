<?php

namespace App\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Helper;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BulkOrderInfoPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TikTokHttp;


    private BulkOutboundOrder $bulkOutboundOrder;       // 出库单
    private string $fromState;                          // 转换前的状态
    private string $toState;                            // 转换到的状态
    private string $tag;                                // 拆分或合并标签

    protected array|null $batchUuidAndUsers;


    /**
     * 一件代发出库单信息推送
     *
     * @param  BulkOutboundOrder  $bulkOutboundOrder
     * @param  string             $fromState
     * @param  string             $toState
     *
     */
    public function __construct(BulkOutboundOrder $bulkOutboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->bulkOutboundOrder = $bulkOutboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->tag = $this->getTag($bulkOutboundOrder);
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * 获取订单标签
     *
     * @param  BulkOutboundOrder  $bulkOutboundOrder
     *
     * @return string
     */
    private function getTag(BulkOutboundOrder $bulkOutboundOrder): string
    {
        $tag = strtolower($bulkOutboundOrder->tkOriginalOrder()->first()->split_or_combine_tag);
        if ($tag == strtolower(TkOriginalOrder::SPLIT_TAG)) {
            return TkOriginalOrder::SPLIT_TAG;
        } elseif ($tag == strtolower(TkOriginalOrder::COMBINE_TAG)) {
            return TkOriginalOrder::COMBINE_TAG;
        } else {
            return TkOriginalOrder::NORMAL_TAG;
        }
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        // 加强校验：小包订单不推送
        if ($this->bulkOutboundOrder->isSmallOrder()) {
            return;
        }

        // 拆单 多个outbound_order_id对应一个tk_original_order_id 合并 一个outbound_order_id对应多个tk_original_order_id
        $tkOrders = $this->bulkOutboundOrder->tkOriginalOrder()->get();
        $shopInfo = $tkOrders->first()->thirdPartyShopInfo;

        // 合单 一个outbound_order_id对应多个tk_original_order_id 但是package_id是一样的
        $packageId = (string)$tkOrders->first()->pivot->package_id; /** @phpstan-ignore-line */
        $tkOrderIds = $tkOrders->pluck('tk_order_id')->implode(',');
        $createTime = $this->bulkOutboundOrder->created_at->toDateTimeString();
        $pickupTime = $this->bulkOutboundOrder->confirm_at;
        $shippingOriginCountry = 'US';
        $timeZone = 'UTC+8';
        $shippedTime = $this->bulkOutboundOrder->updated_at->toDateTimeString();
        $handOverTime = $this->bulkOutboundOrder->created_at->toDateTimeString();
        $shippingProviderId = (string)$tkOrders->first()->pivot->shipping_provider_id; /** @phpstan-ignore-line */
        // 直接取分发的时候的tracking_number
        $trackingNumber = (string)$tkOrders->first()->pivot->tracking_number; /** @phpstan-ignore-line */
        // 取箱子里的sku
        $skuList = $this->bulkOutboundOrder->items->map(function ($item) {
            return [
                'quantity' => (string)$item->count,
            ];
        });

        // 数据格式
        $formData = [
            'package' => [
                [
                    'package_id'              => $packageId,
                    // 'order_id'                => $tkOrderId,
                    'create_time'             => $createTime,
                    'pickup_time'             => $pickupTime,
                    'shipping_origin_country' => $shippingOriginCountry,
                    'time_zone'               => $timeZone,
                    'shipped_time'            => $shippedTime,
                    'hand_over_time'          => $handOverTime,
                    'shipping_provider_id'    => $shippingProviderId,
                    'tracking_number'         => $trackingNumber,
                    'sku_list'                => $skuList,
                ]
            ]
        ];

        // 已确认非必传或者是传其中一个 当一个包裹包含多个tk订单的时候，这里就先这样处理
        if ($this->tag !== TkOriginalOrder::COMBINE_TAG) {
            $formData['package'][0]['order_ids'] = $tkOrderIds;
        }

        $append = [
            'tag'        => $this->tag,
            'from_state' => $this->fromState,
            'to_state'   => $this->toState,
            'package_id' => $packageId,
            'order_ids'  => $tkOrderIds,
        ];
        $feedback = TikTokHttp::packageFulfillmentInformationFeedback('package-fulfillment-information-feedback', $shopInfo, $formData, $append, Feishu::LEVEL_ERROR);
        $state = $feedback['success'] ? TkOrderOutboundOrderMap::FEEDBACK_SUCCESS : TkOrderOutboundOrderMap::FEEDBACK_FAILED;
        $tkOrderState = $feedback['success'] ? TkOriginalOrder::FEEDBACK_SUCCESS : TkOriginalOrder::FEEDBACK_FAILED;

        // 更新一下中间表的状态 拆单 拆的时候只会更新一条中间表记录 合单 会更新多条中间表记录
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $tkOrders->each(fn (TkOriginalOrder $item) => $item->pivot->update(['state' => $state])); /** @phpstan-ignore-line */
        // 更新tk原始订单状态
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $tkOriginalOrders = $this->bulkOutboundOrder->tkOriginalOrder;
        if ($this->tag == TkOriginalOrder::COMBINE_TAG) {
            $tkOriginalOrders->each(function ($tkOriginalOrder) use ($tkOrderState) {
                $tkOriginalOrder->state = $tkOrderState;
                $tkOriginalOrder->save();
            });
        } else {
            // 暂定 拆单的时候一个包裹成功,直接标记订单成功
            $tkOriginalOrder = $tkOriginalOrders->first();
            $tkOriginalOrder->state = $tkOrderState;
            $tkOriginalOrder->save();
        }
    }
}
