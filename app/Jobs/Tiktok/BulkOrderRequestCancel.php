<?php

namespace App\Jobs\Tiktok;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\BulkOutboundOrder;
use App\Services\Internal\Notify\Feishu;
use App\Services\Notify\TikTokNotify;
use App\Services\TikTok\Logic\CancelOrdersLogic;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class BulkOrderRequestCancel implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private BulkOutboundOrder $bulkOutboundOrder;
    private Collection $tkOrders;
    private string $tag;
    private ThirdPartyShopInfo $shopInfo;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(BulkOutboundOrder $bulkOutboundOrder)
    {
        $this->bulkOutboundOrder = $bulkOutboundOrder;
        // 合并单找到多个tk订单 拆分单找到一个tk订单
        $this->tkOrders = $bulkOutboundOrder->tkOriginalOrder()->get();
        $this->tag = $this->getTag($bulkOutboundOrder);
        $this->shopInfo = $this->tkOrders->first()->thirdPartyShopInfo;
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
        try {
            DB::transaction(function () {
                // 循环取消tk订单
                foreach ($this->tkOrders as $tkOrder) {
                    CancelOrdersLogic::requestCancelBulkOrder($this->shopInfo, $tkOrder, $this->bulkOutboundOrder, CancelOrdersLogic::TYPE_ADMIN_DELETE);
                }
            });
        } catch (Throwable $th) {
            // tk三方面单取消失败
            $errorMessage = $th->getMessage();
            $tkOrderIdsStr = $this->bulkOutboundOrder->id . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
            $reasonSuffix = 'bulk_outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk请求三方面单取消失败：';

            $reasonType = match ($this->tag) {
                strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
                strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
                default => '普通单',
            };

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
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'adminCancelBulkOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
