<?php

namespace App\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\Services\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BulkOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private BulkOutboundOrder $bulkOutboundOrder;
    private ThirdPartyShopInfo $shopInfo;
    private Collection $orders;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, Collection $orders, BulkOutboundOrder $bulkOutboundOrder)
    {
        $this->shopInfo = $shopInfo;
        $this->orders = $orders;                        # 如果是合单有多个订单，如果是拆单只有一个订单
        $this->bulkOutboundOrder = $bulkOutboundOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->orders->first();                                         # tk订单
        $splitOrCombineTag = strtolower($firstTkOriginalOrder->split_or_combine_tag);           # 拆单或合单标记
        $bulkOutboundOrder = $this->bulkOutboundOrder;                                          # 大宗出库订单

        // 特殊情况处理 特殊情况处理 拆单外部是循环处理 如果某个失败了 后续的都不处理 TODO：后续补充
        if ($splitOrCombineTag === strtolower(TkOriginalOrder::SPLIT_TAG) && $firstTkOriginalOrder->state === TkOriginalOrder::STATE_BULK_ORDER_CONFIRM_FAIL) {
            $firstTkOriginalOrder->BulkOutboundOrders()->detach($bulkOutboundOrder->id);
            $bulkOutboundOrder->delete();
            return;
        }

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(fn ($items) => $items->sum('count'));
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($bulkOutboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(implode(';', $inSufficientCommodities));
                }
                $bulkOutboundOrder->runEvent('to_lock_and_sort');
            });
        } catch (\Throwable $th) {
            // tk三方单确认失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $bulkOutboundOrder->id . '，tk订单id：' . $this->orders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-bulk_outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk三方单确认失败：';

            $reasonType = match ($splitOrCombineTag) {
                strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
                strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
                default => '普通单',
            };
            $reason = $reasonPrefix . $reasonType . $reasonSuffix;

            $appendData = [
                'shop_id'                => $this->shopInfo->id,
                'shop_name'              => $this->shopInfo->shop_name,
                'user_id'                => $this->shopInfo->user_id,
                'tk_order_id'            => $this->orders->pluck('tk_order_id')->toArray(),
                'status'                 => $this->orders->pluck('status')->toArray(),
                'state'                  => $this->orders->pluck('state')->toArray(),
                'split_or_combine_tag'   => $this->orders->pluck('split_or_combine_tag')->toArray(),
                'shipping_type'          => $this->orders->pluck('shipping_type')->toArray(),
                'fulfillment_type'       => $this->orders->pluck('fulfillment_type')->toArray(),
                'bulk_outbound_order_id' => $this->bulkOutboundOrder->id,
                'reason'                 => $reason,
                'error_message'          => $errorMessage,
                'trace'                  => $th->getTraceAsString(),
            ];

            // 飞书通知
            TikTokNotify::tkOrderJobFail($this->shopInfo, 'confirmBulkOrderFail', json_encode($appendData, JSON_UNESCAPED_UNICODE), Feishu::LEVEL_ERROR);

            $detachOrders = function () {
                // tk订单解绑 合单从大宗单找打tk单 一个大宗单对应多个tk单
                $this->bulkOutboundOrder->tkOriginalOrder()->detach($this->orders->pluck('id')->toArray());
                // 删除大宗出库订单
                $this->bulkOutboundOrder->delete();
            };

            if ($splitOrCombineTag === strtolower(TkOriginalOrder::SPLIT_TAG)) {
                // 拆单 一个tk单对应多个大宗出库单
                $firstTkOriginalOrder->BulkOutboundOrders()->get()->each(function (BulkOutboundOrder $bulkOutboundOrder) use ($firstTkOriginalOrder) {
                    // 解除这个单下关联的N个大宗出库单
                    $firstTkOriginalOrder->BulkOutboundOrders()->detach($bulkOutboundOrder->id);
                    $bulkOutboundOrder->delete();
                });
            } else {
                // 普通单或合单
                $detachOrders();
            }

            // 多个或者一个tk单去更新下订单状态为 异常->大宗单确认失败
            $this->orders->each(function (TkOriginalOrder $tkOriginalOrder) use ($reason, $errorMessage) {
                $tkOriginalOrder->update([
                    'state'           => TkOriginalOrder::STATE_BULK_ORDER_CONFIRM_FAIL,
                    'abnormal_reason' => $reason . ':' . $errorMessage,
                ]);
            });
        }
    }
}
