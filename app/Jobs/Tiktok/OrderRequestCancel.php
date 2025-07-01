<?php

namespace App\Jobs\Tiktok;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\CancelOrdersLogic;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Throwable;

class OrderRequestCancel implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private OutboundOrder $outboundOrder;
    private Collection $tkOrders;
    private string $tag;
    private ThirdPartyShopInfo $shopInfo;

    protected array|null $batchUuidAndUsers;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(OutboundOrder $outboundOrder, array|null $batchUuidAndUsers = null)
    {
        $this->outboundOrder = $outboundOrder;
        // 合并单找到多个tk订单 拆分单找到一个tk订单
        $this->tkOrders = $outboundOrder->tkOriginalOrder()->get();
        $this->tag = $this->getTag($outboundOrder);
        $this->shopInfo = $this->tkOrders->first()->thirdPartyShopInfo;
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
        $needMark = false;
        foreach ($this->tkOrders as $tkOrder) {
            try {
                $cancelRes = CancelOrdersLogic::requestCancelOrder($this->shopInfo, $tkOrder, $this->outboundOrder, CancelOrdersLogic::TYPE_ADMIN_DELETE);
                if (!$cancelRes['success']) {
                    throw new LogicException("至美通请求tk取消一件代发订单失败：" . $cancelRes['msg']);
                }
                $needMark = true;
            } catch (Throwable $th) {
                // tk一件代发取消失败
                $errorMessage = $th->getMessage();
                $tkOrderIdsStr = $this->outboundOrder->id . '，tk订单id：' . $this->tkOrders->pluck('tk_order_id')->implode(',');
                $reasonSuffix = '-outbound_order_id：' . $tkOrderIdsStr;
                $reasonPrefix = '请求tk取消一件代发失败：';

                $reasonType = match ($this->tag) {
                    TkOriginalOrder::SPLIT_TAG => '拆单',
                    TkOriginalOrder::COMBINE_TAG => '合单',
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
                    'outbound_order_id'    => $this->outboundOrder->id,
                    'reason'               => $reason,
                    'error_message'        => $errorMessage,
                    'trace'                => $th->getTraceAsString(),
                ];
                // 飞书通知
                TikTokNotify::tkOrderJobNotify($this->shopInfo, 'adminCancelOrderFail', $appendData, Feishu::LEVEL_WARN);
            }
        }
        // 这里有一些极端情况 合并包裹的时候有需要循环去取消tk原始订单，有可能部分成功，部分失败
        // 但是只要有一单成功，后续tk的取消请求就会过来，后面的代码会把这个包裹取消
        // 所以这里只要有一单成功就所有的原始tk订单都标记为管理员删除同时会记录请求失败的日志到数据库
        if ($needMark) {
            // 取消成功后标记订单状态
            $this->tkOrders->each(function (TkOriginalOrder $tkOriginalOrder) {
                $tkOriginalOrder->state = TkOriginalOrder::STATE_ADMIN_DELETE;
                $tkOriginalOrder->save();
            });
        }
    }
}
