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

class CustomerLabelOrderExceptionStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private OutboundOrder $bulkOutboundOrder;       // 大宗出库单
    private string $fromState;                          // 转换前的状态
    private string $toState;                            // 转换到的状态
    private string $tag;                                // 订单标签
    private ThirdPartyShopInfo $shopInfo;

    protected array|null $batchUuidAndUsers;


    /**
     * @desc 小包订单状态变更信息推送
     *
     * @param  OutboundOrder  $bulkOutboundOrder
     * @param  string             $fromState
     * @param  string             $toState
     *
     */
    public function __construct(OutboundOrder $bulkOutboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->bulkOutboundOrder = $bulkOutboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->tag = $this->getTag($bulkOutboundOrder);
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * 获取订单标签
     *
     * @param  OutboundOrder  $bulkOutboundOrder
     *
     * @return string
     */
    private function getTag(OutboundOrder $bulkOutboundOrder): string
    {
        $firstOrder = $bulkOutboundOrder->tkOriginalOrder()->first();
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
        if (OutboundOrder::onlyTrashed()->find($this->bulkOutboundOrder->id)) {
            return;
        }

        // @codingStandardsIgnoreStart
        try {
            DB::beginTransaction();
            if ($this->tag == TkOriginalOrder::COMBINE_TAG) {
                // 合单 一个出库单对应多个tk订单
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $this->bulkOutboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) {
                    // 解除订单关联
                    $tkOriginalOrder->bulkOutboundOrders()->detach($this->bulkOutboundOrder->id);
                    // 标记订单为异常
                    $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                    $tkOriginalOrder->abnormal_reason = '三方带面单-system_rollback:label错误or追踪号错误';
                    $tkOriginalOrder->abnormal_code = TiktokException::ORDER_ROLLBACK['code'];
                    $tkOriginalOrder->save();
                });
                // 删除出库单
                $this->bulkOutboundOrder->delete();
            } else {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder = $this->bulkOutboundOrder->tkOriginalOrder->first();
                // 拆单 一个tk订单对应多个出库单 删除被拆到的出库单
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder->bulkOutboundOrders->each(function ($bulkOutboundOrder) use ($tkOriginalOrder) {
                    // 解除关联
                    $tkOriginalOrder->bulkOutboundOrders()->detach($bulkOutboundOrder->id);
                    // 删除出库单
                    $bulkOutboundOrder->delete();
                    // 是不是可能有的出库单无法被删除的情况 这里可能性不大
                });
                // 标记被拆的单为异常
                $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                $tkOriginalOrder->abnormal_reason = '三方带面单-system_rollback:label错误or追踪号错误';
                $tkOriginalOrder->abnormal_code = TiktokException::ORDER_ROLLBACK['code'];
                $tkOriginalOrder->save();
            }

            $message = [
                'bulk_outbound_order_id' => $this->bulkOutboundOrder->id,
                'from_state'             => $this->fromState,
                'to_state'               => $this->toState,
                'tag'                    => $this->tag,
                'tk_original_order_id'   => $this->bulkOutboundOrder->tkOriginalOrder()->get()->pluck('id')->toArray(),
                'msg'                    => '三方带面单-system_rollback:label错误or追踪号错误',
            ];
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'bulkOrderExceptionNotify', $message, Feishu::LEVEL_WARN);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $message = [
                'bulk_outbound_order_id' => $this->bulkOutboundOrder->id,
                'from_state'             => $this->fromState,
                'to_state'               => $this->toState,
                'tag'                    => $this->tag,
                'tk_original_order_id'   => $this->bulkOutboundOrder->tkOriginalOrder()->get()->pluck('id')->toArray(),
                'msg'                    => '回滚tiktok订单失败',
                'error'                  => $e->getMessage(),
                'trace'                  => $e->getTraceAsString()
            ];
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'commonErrorNotify', $message, Feishu::LEVEL_ERROR);
        }
        // @codingStandardsIgnoreEnd
    }
}
