<?php

namespace App\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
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

class BulkOrderCancelStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private ThirdPartyShopInfo $shopInfo;
    private Collection $orders;
    private BulkOutboundOrder $outboundOrder;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, Collection $orders)
    {
        $this->shopInfo = $shopInfo;
        $this->orders = $orders;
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
        $outboundOrder = $firstTkOriginalOrder->BulkOutboundOrders()->first();

        if ($splitOrCombineTag === strtolower(TkOriginalOrder::COMBINE_TAG)) {
            $this->orders = $outboundOrder->tkOriginalOrder()->get();
        }

        try {
            DB::transaction(function () {
                CancelOrdersLogic::cancelOrder($this->orders);
            });
            $message = 'outbound_order_id：' . $outboundOrder->id;
            $message .= "，tk订单id：" . $this->orders->pluck('tk_order_id')->implode(',') . PHP_EOL;
            $message .= '取消原因：' . $firstTkOriginalOrder->cancel_reason;
            if ($firstTkOriginalOrder->state == TkOriginalOrder::STATE_ADMIN_DELETE) {
                $message .= '(管理员删单)';
            }
            TikTokNotify::tkOrderCancellationNotify($message, Feishu::LEVEL_INFO);
        } catch (\Throwable $th) {
            // tk一件代发取消失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $outboundOrder->id . '，tk订单id：' . $this->orders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk一件代发取消失败：';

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
            TikTokNotify::tkOrderJobFail($this->shopInfo, 'cancelBulkOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
