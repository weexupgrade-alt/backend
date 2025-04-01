<?php

namespace App\Jobs\Tiktok;

use App\Models\Tiktok\ThirdPartyShopInfo;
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

class OrderCancelStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private ThirdPartyShopInfo $shopInfo;
    private Collection $tkOrders;
    private OutboundOrder $outboundOrder;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, Collection $tkOrders)
    {
        $this->shopInfo = $shopInfo;
        $this->tkOrders = $tkOrders;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        /** @var TkOriginalOrder $firstTkOriginalOrder */
        $firstTkOriginalOrder = $this->tkOrders->first();                                      # tk订单
        $splitOrCombineTag = strtolower($firstTkOriginalOrder->split_or_combine_tag);        # 拆单或合单标记
        $outboundOrders = $firstTkOriginalOrder->outboundOrders;

        // 合单时会有多个TK订单，拆单、普通单情况下只有一个TK单
        if ($splitOrCombineTag === strtolower(TkOriginalOrder::COMBINE_TAG)) {
            $this->tkOrders = $outboundOrders->first()->tkOriginalOrder()->get();
        }

        try {
            DB::transaction(function () {
                CancelOrdersLogic::cancelOrder($this->tkOrders);
            });
            $message = 'outbound_order_id：' . $outboundOrders->pluck('id')->implode(',');
            $message .= "，tk订单id：" . $this->tkOrders->pluck('tk_order_id')->implode(',') . PHP_EOL;
            $message .= '取消原因：' . $this->tkOrders->pluck('cancel_reason')->unique()->implode(',');
            if ($firstTkOriginalOrder->state == TkOriginalOrder::STATE_ADMIN_DELETE) {
                $message .= '(管理员删单)';
            }
            TikTokNotify::tkOrderCancellationNotify($message, Feishu::LEVEL_INFO);
        } catch (\Throwable $th) {
            // tk一件代发取消失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $outboundOrders->pluck('id')->implode(',') . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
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
                'tk_order_id'          => $this->tkOrders->pluck('tk_order_id')->toArray(),
                'status'               => $this->tkOrders->pluck('status')->toArray(),
                'state'                => $this->tkOrders->pluck('state')->toArray(),
                'split_or_combine_tag' => $this->tkOrders->pluck('split_or_combine_tag')->toArray(),
                'shipping_type'        => $this->tkOrders->pluck('shipping_type')->toArray(),
                'fulfillment_type'     => $this->tkOrders->pluck('fulfillment_type')->toArray(),
                'outbound_order_id'    => $outboundOrders->pluck('id')->toArray(),
                'reason'               => $reason,
                'error_message'        => $errorMessage,
                'trace'                => $th->getTraceAsString(),
            ];
            // 飞书通知
            TikTokNotify::tkOrderJobFail($this->shopInfo, 'cancelOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
