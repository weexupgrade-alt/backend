<?php

namespace App\Jobs\Tiktok;

use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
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

class OrderRequestCancel implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private OutboundOrder $outboundOrder;
    private Collection $tkOrders;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(OutboundOrder $outboundOrder)
    {
        $this->outboundOrder = $outboundOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $outboundOrder = $this->outboundOrder;
        $this->tkOrders = $outboundOrder->tkOriginalOrder()->get();

        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->tkOrders->first();                                      # tk订单
        $splitOrCombineTag = strtolower($firstTkOriginalOrder->split_or_combine_tag);        # 拆单或合单标记
        $shopInfo = $firstTkOriginalOrder->thirdPartyShopInfo;

        try {
            DB::transaction(function () use ($outboundOrder) {
                foreach ($this->tkOrders as $tkOrder) {
                    CancelOrdersLogic::requestCancelOrder($tkOrder, $outboundOrder, CancelOrdersLogic::TYPE_ADMIN_DELETE);
                }
            });
        } catch (\Throwable $th) {
            // tk一件代发取消失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $outboundOrder->id . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk请求一件代发取消失败：';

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
                'outbound_order_id'    => $outboundOrder->id,
                'reason'               => $reason,
                'error_message'        => $errorMessage,
                'trace'                => $th->getTraceAsString(),
            ];
            // 飞书通知
            TikTokNotify::tkOrderJobFail($shopInfo, 'requestCancelOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
