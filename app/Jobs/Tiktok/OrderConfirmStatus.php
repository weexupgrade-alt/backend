<?php

namespace App\Jobs\Tiktok;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private ThirdPartyShopInfo $shopInfo;
    private Collection $orders;                 # tk订单集合
    private OutboundOrder $outboundOrder;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, Collection $orders, OutboundOrder $outboundOrder)
    {
        $this->shopInfo = $shopInfo;
        $this->orders = $orders;
        $this->outboundOrder = $outboundOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->orders->first();                                      # tk订单
        $splitOrCombineTag = strtolower($firstTkOriginalOrder->split_or_combine_tag);        # 拆单或合单标记
        $outboundOrder = $this->outboundOrder;

        // 特殊情况处理 拆单外部是循环处理 如果某个失败了 后续的都不处理 TODO：后续补充
        if ($splitOrCombineTag === strtolower(TkOriginalOrder::SPLIT_TAG) && $firstTkOriginalOrder->state === TkOriginalOrder::STATE_ORDER_CONFIRM_FAIL) {
            // 解除当前的小包单和tk订单的关系
            $firstTkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
            // 删除小包出库订单
            $outboundOrder->delete();
            return;
        }

        try {
            DB::transaction(function () use ($outboundOrder) {
                // 检查库存是否足够
                $orderItems = $outboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(fn($items) => $items->count());
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($outboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(implode(';', $inSufficientCommodities));
                }
                $outboundOrder->runEvent("confirm");
            });
        } catch (\Throwable $th) {
            // tk小包出库单确认失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $outboundOrder->id . '，tk订单id：' . $this->orders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk小包单确认失败：';

            $reasonType = match ($splitOrCombineTag) {
                strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
                strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
                default => '普通单',
            };

            $reason = $reasonPrefix . $reasonType . $reasonSuffix;

            $appendData = [
                'shop_id'              => $this->shopInfo->id,
                'shop_name'            => $this->shopInfo->shop_name,
                'user_id'              => $this->shopInfo->user_id,
                'tk_order_id'          => $this->orders->pluck('tk_order_id')->toArray(),
                'status'               => $this->orders->pluck('status')->toArray(),
                'state'                => $this->orders->pluck('state')->toArray(),
                'split_or_combine_tag' => $this->orders->pluck('split_or_combine_tag')->toArray(),
                'shipping_type'        => $this->orders->pluck('shipping_type')->toArray(),
                'fulfillment_type'     => $this->orders->pluck('fulfillment_type')->toArray(),
                'outbound_order_id'    => $outboundOrder->id,
                'reason'               => $reason,
                'error_message'        => $errorMessage,
                'trace'                => $th->getTraceAsString(),
            ];
            // 飞书通知
            TikTokNotify::tkOrderJobFail($this->shopInfo, 'confirmOrderFail', json_encode($appendData, JSON_UNESCAPED_UNICODE), Feishu::LEVEL_ERROR);

            $detachOrders = function () {
                // tk订单解绑
                $this->outboundOrder->tkOriginalOrder()->detach($this->orders->pluck('id')->toArray());
                // 删除小包出库订单
                $this->outboundOrder->delete();
            };

            if ($splitOrCombineTag === strtolower(TkOriginalOrder::SPLIT_TAG)) {
                // 拆单 一个tk订单对应多个小包出库单
                $firstTkOriginalOrder->outboundOrders()->get()->each(function (OutboundOrder $outboundOrder) use ($firstTkOriginalOrder) {
                    // 循环解除这个tk订单对应的小包出库单-在这单确认失败之前创建的小包出库单
                    $firstTkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
                    $outboundOrder->delete();
                });
            } else {
                $detachOrders();
            }

            // 多个或者一个tk单去更新下订单状态为 异常->小包单确认失败
            $this->orders->each(function (TkOriginalOrder $order) use ($reason, $errorMessage) {
                $order->update(['state' => TkOriginalOrder::STATE_ORDER_CONFIRM_FAIL, 'abnormal_reason' => $reason . ':' . $errorMessage]);
            });
        }
    }
}
