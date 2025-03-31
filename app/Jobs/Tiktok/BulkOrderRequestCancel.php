<?php

namespace App\Jobs\Tiktok;

use App\Models\Tiktok\TkOriginalOrder;
use App\BulkOutboundOrder;
use App\Services\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use App\Services\TikTok\Logic\CancelOrdersLogic;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BulkOrderRequestCancel implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private BulkOutboundOrder $bulkOutboundOrder;
    private Collection $tkOrders;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(BulkOutboundOrder $bulkOutboundOrder)
    {
        $this->bulkOutboundOrder = $bulkOutboundOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $bulkOutboundOrder = $this->bulkOutboundOrder;
        // 合并单找到多个tk订单 拆分单找到一个tk订单
        $this->tkOrders = $bulkOutboundOrder->tkOriginalOrder()->get();

        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->tkOrders->first();                                    # tk订单
        $splitOrCombineTag = strtolower($firstTkOriginalOrder->split_or_combine_tag);        # 拆单或合单标记
        $shopInfo = $firstTkOriginalOrder->thirdPartyShopInfo;

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 循环取消tk订单
                foreach ($this->tkOrders as $tkOrder) {
                    CancelOrdersLogic::requestCancelBulkOrder($tkOrder, $bulkOutboundOrder, CancelOrdersLogic::TYPE_ADMIN_DELETE);
                }
            });
        } catch (\Throwable $th) {
            // tk三方面单取消失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $bulkOutboundOrder->id . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk请求三方面单取消失败：';

            $reasonType = match ($splitOrCombineTag) {
                strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
                strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
                default => '普通单',
            };

            $reason = $reasonPrefix . $reasonType . $reasonSuffix;

            $appendData = [
                'shop_id'              => $shopInfo->id,
                'shop_name'            => $shopInfo->shop_name,
                'user_id'              => $shopInfo->user_id,
                'tk_order_id'          => $this->tkOrders->pluck('tk_order_id')->toArray(),
                'status'               => $this->tkOrders->pluck('status')->toArray(),
                'state'                => $this->tkOrders->pluck('state')->toArray(),
                'split_or_combine_tag' => $this->tkOrders->pluck('split_or_combine_tag')->toArray(),
                'shipping_type'        => $this->tkOrders->pluck('shipping_type')->toArray(),
                'fulfillment_type'     => $this->tkOrders->pluck('fulfillment_type')->toArray(),
                'outbound_order_id'    => $bulkOutboundOrder->id,
                'reason'               => $reason,
                'error_message'        => $errorMessage,
                'trace'                => $th->getTraceAsString(),
            ];
            // 飞书通知
            TikTokNotify::tkOrderJobFail($shopInfo, 'requestCancelBulkOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
