<?php

namespace App\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class BulkOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private ThirdPartyShopInfo $shopInfo;
    private Collection $tkOrders;
    private BulkOutboundOrder $bulkOutboundOrder;

    protected array|null $batchUuidAndUsers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, Collection $tkOrders, BulkOutboundOrder $bulkOutboundOrder, array|null $batchUuidAndUsers = null)
    {
        $this->shopInfo = $shopInfo;
        $this->tkOrders = $tkOrders;                        # 如果是合单有多个订单，如果是拆单只有一个订单
        $this->bulkOutboundOrder = $bulkOutboundOrder;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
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
        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->tkOrders->first();                                           # tk订单
        $tag = strtolower($firstTkOriginalOrder->split_or_combine_tag);                             # 拆单或合单标记
        $bulkOutboundOrder = $this->bulkOutboundOrder;                                              # 大宗出库订单

        // 特殊情况处理 特殊情况处理 拆单外部是循环处理 如果某个失败了 后续的都不处理
        if ($tag === strtolower(TkOriginalOrder::SPLIT_TAG) && $firstTkOriginalOrder->state === TkOriginalOrder::STATE_BULK_ORDER_CONFIRM_FAIL) {
            $firstTkOriginalOrder->bulkOutboundOrders()->detach($bulkOutboundOrder->id);
            $bulkOutboundOrder->delete();
            return;
        }

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                /** @psalm-suppress TooFewArguments */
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
                    throw new TiktokException(TiktokException::OUT_OF_STOCK['msg'] . ':' . implode(';', $inSufficientCommodities), TiktokException::OUT_OF_STOCK['code']);
                }
                $bulkOutboundOrder->runEvent('confirming');
            });
        } catch (Throwable $th) {
            // tk三方单确认失败
            // @codingStandardsIgnoreStart 下面的中文只是推送到飞书 和 记录到表格，不会给到客户， 先忽略
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $bulkOutboundOrder->id . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-bulk_outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk三方单确认失败：';

            $reasonType = match ($tag) {
                strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
                strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
                default => '普通单',
            };

            // @codingStandardsIgnoreEnd
            $reason = $reasonPrefix . $reasonType . $reasonSuffix;

            $appendData = [
                'shop_id'                => $this->shopInfo->id,
                'shop_name'              => $this->shopInfo->shop_name,
                'user_id'                => $this->shopInfo->user_id,
                'tk_order_id'            => $this->tkOrders->pluck('tk_order_id')->toArray(),
                'status'                 => $this->tkOrders->pluck('status')->toArray(),
                'state'                  => $this->tkOrders->pluck('state')->toArray(),
                'split_or_combine_tag'   => $this->tkOrders->pluck('split_or_combine_tag')->toArray(),
                'shipping_type'          => $this->tkOrders->pluck('shipping_type')->toArray(),
                'fulfillment_type'       => $this->tkOrders->pluck('fulfillment_type')->toArray(),
                'bulk_outbound_order_id' => $this->bulkOutboundOrder->id,
                'reason'                 => $reason,
                'error_message'          => $errorMessage,
                'trace'                  => $th->getTraceAsString(),
            ];

            // 飞书通知
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'confirmBulkOrderFail', $appendData, Feishu::LEVEL_ERROR);

            $detachOrders = function () {
                // tk订单解绑 合单从大宗单找打tk单 一个大宗单对应多个tk单
                $this->bulkOutboundOrder->tkOriginalOrder()->detach($this->tkOrders->pluck('id')->toArray());
                // 删除大宗出库订单
                $this->bulkOutboundOrder->delete();
            };

            if ($tag === strtolower(TkOriginalOrder::SPLIT_TAG)) {
                // 拆单 一个tk单对应多个大宗出库单
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $firstTkOriginalOrder->bulkOutboundOrders->each(function (BulkOutboundOrder $bulkOutboundOrder) use ($firstTkOriginalOrder) {
                    // 解除这个单下关联的N个大宗出库单
                    $firstTkOriginalOrder->bulkOutboundOrders()->detach($bulkOutboundOrder->id);
                    $bulkOutboundOrder->delete();
                });
            } else {
                // 普通单或合单
                $detachOrders();
            }

            // 多个或者一个tk单去更新下订单状态为 异常->大宗单确认失败
            $this->tkOrders->each(function (TkOriginalOrder $tkOriginalOrder) use ($reason, $errorMessage, $th) {
                $tkOriginalOrder->update([
                    'state'           => TkOriginalOrder::STATE_BULK_ORDER_CONFIRM_FAIL,
                    'abnormal_reason' => $reason . ':' . $errorMessage . '调用大宗单确认接口失败：' . $th->getTraceAsString(), // @codingStandardsIgnoreLine
                    'abnormal_code'   => $th->getCode() ?? null, /** @phpstan-ignore-line */
                ]);
            });
        }
    }
}
