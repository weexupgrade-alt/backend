<?php

namespace App\Jobs\Tiktok;

use App\Helper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\CancelOrdersLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\PullOrdersLogic;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderCancelStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private ThirdPartyShopInfo $shopInfo;
    private TkOriginalOrder $tkOrder;
    private string $tag;

    protected array|null $batchUuidAndUsers;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(ThirdPartyShopInfo $shopInfo, TkOriginalOrder $tkOrder, array|null $batchUuidAndUsers = null)
    {
        $this->shopInfo = $shopInfo;
        $this->tkOrder = $tkOrder;
        $this->tag = strtolower($tkOrder->split_or_combine_tag);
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
        $outboundOrders = $this->tkOrder->outboundOrders()->get();
        if ($this->tag == strtolower(TkOriginalOrder::COMBINE_TAG) && $outboundOrders->isEmpty() && ($this->tkOrder->state == TkOriginalOrder::STATE_PACKAGE_CHANGE || $this->tkOrder->state == TkOriginalOrder::STATE_ADMIN_DELETE)) {
            // 表明是合并订单里的另外一个订单也被取消了
            // 刷新新订单 && 删除原订单
            PullOrdersLogic::getOrderDetail(collect([$this->tkOrder]));
            $this->tkOrder->delete();
            return;
        }

        $reasonType = match ($this->tag) {
            strtolower(TkOriginalOrder::SPLIT_TAG) => '拆单',
            strtolower(TkOriginalOrder::COMBINE_TAG) => '合单',
            default => '普通单',
        };

        try {
            DB::transaction(function () {
                CancelOrdersLogic::cancelOrder($this->tkOrder, $this->tag);
            });
            $message = '一件代发' . $reasonType . '取消成功' . "\n";
            $message .= "tk订单id：" . $this->tkOrder->tk_order_id . "\n";
            $message .= 'outbound_order_id：' . $outboundOrders->pluck('id')->implode(',') . "\n";
            $message .= '取消原因：' . $this->tkOrder->cancel_reason . "\n";
            if ($this->tkOrder->state == TkOriginalOrder::STATE_ADMIN_DELETE) {
                $message .= '(管理员删单)';
            }
            TikTokNotify::tkOrderCancellationNotify($message, Feishu::LEVEL_INFO);
        } catch (Throwable $th) {
            // tk一件代发取消失败
            $errorMessage = $th->getMessage();
            /** @psalm-suppress UndefinedMagicPropertyFetch,UndefinedMagicMethod */
            $tkOrderIdsStr = $outboundOrders->pluck('id')->implode(',') . '，tk订单id：' . $this->tkOrder->pluck('tk_order_id')->implode(',');
            $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
            $reasonPrefix = 'tk一件代发取消失败：';
            $reason = $reasonPrefix . $reasonType . $reasonSuffix;
            $appendData = [
                'shop_id'              => $this->shopInfo->id,
                'shop_name'            => $this->shopInfo->shop_name,
                'user_id'              => $this->shopInfo->user_id,
                'tk_order_id'          => $this->tkOrder->tk_order_id,
                'status'               => $this->tkOrder->status,
                'state'                => $this->tkOrder->state,
                'split_or_combine_tag' => $this->tkOrder->split_or_combine_tag,
                'shipping_type'        => $this->tkOrder->shipping_type,
                'fulfillment_type'     => $this->tkOrder->fulfillment_type,
                'outbound_order_id'    => $outboundOrders->pluck('id')->toArray(),
                'reason'               => $reason,
                'error_message'        => $errorMessage,
                'trace'                => $th->getTraceAsString(),
            ];
            // 飞书通知
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'cancelOrderFail', $appendData, Feishu::LEVEL_WARN);
        }
    }
}
