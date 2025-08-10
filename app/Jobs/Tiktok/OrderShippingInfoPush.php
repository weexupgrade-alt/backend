<?php

namespace App\Jobs\Tiktok;

use App\Helper;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OrderShippingInfoPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TikTokHttp;

    private OutboundOrder $outboundOrder;   // 出库单
    private string $fromState;              // 转换前的状态
    private string $toState;                // 转换到的状态

    private string $tag;                   // 订单标签


    // 定义那个状态可以触发这个事件
    public const ORDER_STATUS = [
        OutboundOrder::STATE_WAITING_FOR_SORT     // 由于runEvent('confirm'),由于监听全局事件一直在事件递归，所以状态最后变化，但是事件最先执行
    ];

    protected array|null $batchUuidAndUsers;

    /**
     * 小包单发运信息推送
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     *
     * @return void
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->outboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->tag = $this->getTag($outboundOrder);
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * 获取订单标签
     *
     * @param  OutboundOrder  $outboundOrder
     *
     * @return string
     */
    private function getTag(OutboundOrder $outboundOrder): string
    {
        $tag = strtolower($outboundOrder->tkOriginalOrder()->first()->split_or_combine_tag);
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
        // 加强校验：只有一件代发才推送
        if (!$this->outboundOrder->isSmallOrder()) {
            return;
        }

        // 加一个判定, 如果在推送之前这个单被取消了, 那么就不推送了发运信息了
        if (OutboundOrder::onlyTrashed()->find($this->outboundOrder->id)) {
            return;
        }

        $tkOrders = $this->outboundOrder->tkOriginalOrder()->get();
        // 一个包裹包含多个tk订单, 如果是合单并且已经发运了, 那么不再发运TODO 合并类型的订单一个包裹有多个tk订单,需要发多次请求,目前只处理普通单
        if ($this->tag == TkOriginalOrder::COMBINE_TAG && $tkOrders->first()->pivot->state == TkOrderOutboundOrderMap::MARK_AS_SHIPPED) { /** @phpstan-ignore-line */
            return;
        }

        $shippingChannelKey = $this->outboundOrder->shipping_channel_key;
        // 测试环境临时调整 UPS_GRD 的追踪号
        if (config('tiktok.env') !== 'production' && $shippingChannelKey == 'UPS_GRD') {
            $trackingNumber = intval(microtime(true) * 10000);
            $this->outboundOrder->tracking_no = (string)$trackingNumber;
            $this->outboundOrder->save();
        }

        $shopInfo = $tkOrders->first()->thirdPartyShopInfo;
        $trackingNumber = $this->outboundOrder->tracking_no;
        $carrierName = config('tiktok.carrier_map')[$shippingChannelKey];
        $shippingProviderId = config('tiktok.shipping_provider_id_map')[$carrierName];

        // 如果是拆单或者单个单那么只能查询到一个关联的tk的订单, 下面的处理获取到的 lien_items_id 是拆单或者单个单的 订单行id
        // 如果是合单那么查询到的是多个关联的tk的订单, 下面的处理获取到的 lien_items_id 是被合单后的订单行id, 因为之前做过合并处理, 每个outbound里都包含相同的 lien_items_id 所以这里做下去重处理
        $orderLineItemIds = $tkOrders
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            ->map(fn (TkOriginalOrder $item) => $item->pivot->order_line_item_ids) /** @phpstan-ignore-line */
            ->collapse()
            ->map(fn ($lineItemId) => (string)$lineItemId)
            ->values()
            ->unique()
            ->toArray();

        // 拆单或者是单个单是一个tk的订单 合单多个tk的订单
        $tkOrderIds = $tkOrders->map(fn (TkOriginalOrder $item) => $item->tk_order_id);

        // 组装请求数据
        $queryData = [
            'order_id' => $tkOrderIds->first()
        ];
        $postData = [
            'tracking_number'      => (string)$trackingNumber,           // 追踪号 tk会校验追踪号是否符合物流商的规则
            'shipping_provider_id' => (string)$shippingProviderId,      //  物流商id
            'order_line_item_ids'  => $orderLineItemIds
        ];
        $append = [
            'tag'                  => $this->tag,
            'form_state'           => $this->fromState,
            'to_state'             => $this->toState,
            'tracking_number'      => $trackingNumber,
            'shipping_provider_id' => $shippingProviderId,
            'carrier_name'         => $carrierName,
            'order_line_item_ids'  => $orderLineItemIds,
            'tk_order_ids'         => $tkOrderIds->toArray(),
            'outbound_order_id'    => $this->outboundOrder->id,
        ];

        // TODO 合并类型的订单一个包裹有多个tk订单,需要发多次请求,目前只处理普通单
        // if ($this->tag == 'split' || $this->tag == 'normal') {
        //     // 如果是拆单那就是发一次请求
        //
        // } else {
        //
        // }

        $markRes = TikTokHttp::sendRequest('mark-package-as-shipped', $shopInfo, $queryData, $postData, $append, Feishu::LEVEL_ERROR);

        if ($markRes['success']) {
            $markData = $markRes['data'];
            // 更新一下中间表的状态 拆单1个tk订单 合单多个tk订单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $tkOrders->each(fn (TkOriginalOrder $item) => $item->pivot->update([ /** @phpstan-ignore-line */
                'state'                  => TkOrderOutboundOrderMap::MARK_AS_SHIPPED,
                'package_id'             => $markData['package_id'] ?? '',
                'shipping_provider_id'   => $shippingProviderId,
                'shipping_provider_name' => $shippingChannelKey,
                'tracking_number'        => $trackingNumber
            ]));
        } else {
            // 更新一下中间表的状态 更新一下中间表的状态 拆单1个tk订单 合单多个tk订单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $tkOrders->each(fn (TkOriginalOrder $item) => $item->pivot->update([ /** @phpstan-ignore-line */
                'state'                  => TkOrderOutboundOrderMap::MARK_AS_SHIPPED_FAILED,
                'shipping_provider_id'   => $shippingProviderId,
                'shipping_provider_name' => $shippingChannelKey,
                'tracking_number'        => $trackingNumber
            ]));
            $this->liftRelation($markRes);
        }
    }


    /**
     * 解除关联
     *
     * @param  array  $markRes
     *
     * @return void
     */
    private function liftRelation(array $markRes): void
    {
        if ($this->tag == TkOriginalOrder::COMBINE_TAG) {
            // 合单 一个出库单对应多个tk订单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $this->outboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) use ($markRes) {
                // 解除这个tk订单对应的出库单 && 删除小包出库订单 && 标记被拆的单为异常
                $tkOriginalOrder->outboundOrders()->detach($this->outboundOrder->id);
                $tkOriginalOrder->state = TkOriginalOrder::STATE_SHIPPING_FAILED;
                $tkOriginalOrder->abnormal_reason = $markRes['msg'];
                $tkOriginalOrder->abnormal_code = TiktokException::MARK_AS_SHIPPED_FAIL['code'];
                $tkOriginalOrder->save();
            });
            $this->outboundOrder->delete();
        } else {
            // 拆单 一个tk订单对应多个出库单 删除被拆到的出库单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $tkOriginalOrder = $this->outboundOrder->tkOriginalOrder->first();
            $tkOriginalOrder->outboundOrders()->get()->each(function ($outboundOrder) use ($tkOriginalOrder) {
                // 解除这个tk订单对应的出库单 && 删除小包出库订单
                $tkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
                $outboundOrder->delete();
                // 这里不太可能会出现一个单子无法被删除的情况,因为是一起确认订单的所以状态不会差的太多
            });
            // 标记被拆的单为异常
            $tkOriginalOrder->state = TkOriginalOrder::STATE_SHIPPING_FAILED;
            $tkOriginalOrder->abnormal_reason = $markRes['msg'];
            $tkOriginalOrder->abnormal_code = TiktokException::MARK_AS_SHIPPED_FAIL['code'];
            $tkOriginalOrder->save();
        }
    }
}
