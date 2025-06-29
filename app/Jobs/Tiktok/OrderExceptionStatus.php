<?php

namespace App\Jobs\Tiktok;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderExceptionStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private OutboundOrder $outboundOrder;   // 小包出库单
    private string $fromState;              // 转换前的状态
    private string $toState;                // 转换到的状态
    private string $tag;                    // 订单标签
    private ThirdPartyShopInfo $shopInfo;

    protected array|null $batchUuidAndUsers;

    /**
     * @desc 小包订单状态变更信息推送
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     *
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->outboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->tag = $this->getTag($outboundOrder);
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
        $firstOrder = $outboundOrder->tkOriginalOrder()->first();
        $splitOrCombineTag = strtolower($firstOrder->split_or_combine_tag);
        $this->shopInfo = $firstOrder->thirdPartyShopInfo;

        if ($splitOrCombineTag == strtolower(TkOriginalOrder::SPLIT_TAG)) {
            return TkOriginalOrder::SPLIT_TAG;
        } elseif ($splitOrCombineTag == strtolower(TkOriginalOrder::COMBINE_TAG)) {
            return TkOriginalOrder::COMBINE_TAG;
        } else {
            return TkOriginalOrder::NORMAL_TAG;
        }
    }


    /**
     * Execute the job.
     *
     * @return void
     * @throws Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        // 针对于拆单的情况，被拆的单有一个失败则全部失败
        if (OutboundOrder::onlyTrashed()->find($this->outboundOrder->id)) {
            return;
        }

        try {
            DB::beginTransaction();
            if ($this->tag == TkOriginalOrder::COMBINE_TAG) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $this->outboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) {
                    $tkOriginalOrder->outboundOrders()->detach($this->outboundOrder->id);
                    $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                    $tkOriginalOrder->abnormal_reason = '小包单-system_rollback:label错误or追踪号错误';
                    $tkOriginalOrder->abnormal_code = TiktokException::ORDER_ROLLBACK['code'];
                    $tkOriginalOrder->save();
                });
                $this->outboundOrder->delete();
            } else {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder = $this->outboundOrder->tkOriginalOrder->first();
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder->outboundOrders->each(function ($outboundOrder) use ($tkOriginalOrder) {
                    $tkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
                    $outboundOrder->delete();
                });
                $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                $tkOriginalOrder->abnormal_reason = '小包单-system_rollback:label错误or追踪号错误';
                $tkOriginalOrder->abnormal_code = TiktokException::ORDER_ROLLBACK['code'];
                $tkOriginalOrder->save();
            }
            $message = [
                'outbound_order_id'    => $this->outboundOrder->id,
                'from_state'           => $this->fromState,
                'to_state'             => $this->toState,
                'tag'                  => $this->tag,
                'tk_original_order_id' => $this->outboundOrder->tkOriginalOrder()->get()->pluck('id')->toArray(),
                'msg'                  => '小包单-system_rollback:label错误or追踪号错误',
            ];
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'orderExceptionNotify', $message, Feishu::LEVEL_WARN);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            $message = [
                'outbound_order_id'    => $this->outboundOrder->id,
                'from_state'           => $this->fromState,
                'to_state'             => $this->toState,
                'tag'                  => $this->tag,
                'tk_original_order_id' => $this->outboundOrder->tkOriginalOrder()->get()->pluck('id')->toArray(),
                'msg'                  => '回滚tiktok订单失败',
                'error'                => $exception->getMessage(),
                'trace'                => $exception->getTraceAsString(),
            ];
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'commonErrorNotify', $message, Feishu::LEVEL_ERROR);
        }
    }
}
