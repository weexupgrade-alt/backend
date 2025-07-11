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
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\PullOrdersLogic;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderCheckStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private OutboundOrder $outboundOrder;               // 大宗出库单
    private string $fromState;                          // 转换前的状态
    private string $toState;                            // 转换到的状态
    private string $tag;                                // 订单标签
    private ThirdPartyShopInfo $shopInfo;

    protected array|null $batchUuidAndUsers;


    /**
     * @desc 小包订单状态变更信息推送
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     *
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
        return $this->transferTag($splitOrCombineTag);
    }


    /**
     * @desc 转换标签
     *
     * @param  string  $splitOrCombineTag
     *
     * @return string
     */
    private function transferTag(string $splitOrCombineTag): string
    {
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
        $historyTkOrderId = $this->outboundOrder->tkOriginalOrder()->get()->pluck('tk_order_id')->toArray();

        try {
            DB::beginTransaction();
            if ($this->tag == TkOriginalOrder::COMBINE_TAG) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder = $this->outboundOrder->tkOriginalOrder;
                $newTkOrder = PullOrdersLogic::getOrderDetail($tkOriginalOrder, false);
                if (!$newTkOrder) {
                    throw new TiktokException(TiktokException::CHECK_ORDER_FAIL['msg'], TiktokException::CHECK_ORDER_FAIL['code']);
                }

                $hasChanges = $this->checkOrderChange($newTkOrder['orders'], $tkOriginalOrder);
                if ($hasChanges) {
                    $this->outboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) {
                        $tkOriginalOrder->outboundOrders()->detach($this->outboundOrder->id);
                        $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                        $tkOriginalOrder->abnormal_reason = '原始订单状发生变化';
                        $tkOriginalOrder->abnormal_code = TiktokException::ORDER_HAS_CHANGE['code'];
                        $tkOriginalOrder->save();
                    });
                    $this->outboundOrder->delete();
                    PullOrdersLogic::updateOrders($newTkOrder['orders'], $this->shopInfo);
                    // 删除被删除的tk订单
                    collect($newTkOrder['orders'])->each(function ($order) {
                        if (strtolower($order['status']) == strtolower(TkOriginalOrder::CANCELLED)) {
                            $tkOriginalOrder = TkOriginalOrder::where('tk_order_id', $order['id'])->first();
                            $tkOriginalOrder->delete();
                        }
                    });
                }
            } else {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $tkOriginalOrder = $this->outboundOrder->tkOriginalOrder->first();
                $newTkOrder = PullOrdersLogic::getOrderDetail(collect([$tkOriginalOrder]), false);
                if (!$newTkOrder) {
                    throw new TiktokException(TiktokException::CHECK_ORDER_FAIL['msg'], TiktokException::CHECK_ORDER_FAIL['code']);
                }

                $hasChanges = $this->checkOrderChange($newTkOrder['orders'], collect([$tkOriginalOrder]));
                if ($hasChanges) {
                    $tkOriginalOrder->outboundOrders->each(function ($outboundOrder) use ($tkOriginalOrder) {
                        $tkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
                        $outboundOrder->delete();
                        // 是不是可能有的出库单无法被删除的情况 这里可能性不大
                    });
                    $tkOriginalOrder->state = TkOriginalOrder::STATE_EXCEPTION;
                    $tkOriginalOrder->abnormal_reason = '原始订单状发生变化';
                    $tkOriginalOrder->abnormal_code = TiktokException::ORDER_HAS_CHANGE['code'];
                    $tkOriginalOrder->save();
                    PullOrdersLogic::updateOrders($newTkOrder['orders'], $this->shopInfo);
                    $tkOriginalOrder->delete();
                }
            }
            if ($hasChanges) {
                $message = [
                    'outbound_order_id' => $this->outboundOrder->id,
                    'from_state'        => $this->fromState,
                    'to_state'          => $this->toState,
                    'tag'               => $this->tag,
                    'tk_order_id'       => $historyTkOrderId,
                    'msg'               => 'tiktok原始订单状状态发生变化',
                ];
                TikTokNotify::tkOrderJobNotify($this->shopInfo, 'orderChangeNotify', $message, Feishu::LEVEL_WARN);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $message = [
                'outbound_order_id' => $this->outboundOrder->id,
                'from_state'        => $this->fromState,
                'to_state'          => $this->toState,
                'tag'               => $this->tag,
                'tk_order_id'       => $historyTkOrderId,
                'msg'               => 'tiktok原始订单状状态发生变化',
                'error'             => $e->getMessage(),
                'trace'             => $e->getTraceAsString()
            ];
            TikTokNotify::tkOrderJobNotify($this->shopInfo, 'commonErrorNotify', $message, Feishu::LEVEL_ERROR);
        }
    }

    /**
     * @desc 检查订单状态是否发生变化
     *
     * @param  array       $orders           最新订单状态
     * @param  Collection  $tkOriginalOrder  数据库订单状态
     *
     * @return bool
     */
    private function checkOrderChange(array $orders, Collection $tkOriginalOrder): bool
    {
        return collect($orders)->contains(function ($order) {
            $cancelled = strtolower($order['status']) == strtolower(TkOriginalOrder::CANCELLED);
            $tagChanged = $this->transferTag($order['split_or_combine_tag'] ?? '') != $this->tag;
            // todo 小包单拉过来的时候没有packageId信息，所以要么发运信息的时候更新订单这里再判断
            // $matchedOrder = $tkOriginalOrder->firstWhere('tk_order_id', $order['id']);
            // if (!$matchedOrder) {
            //     return true;
            // }
            // $packageLabelChanged = ($matchedOrder->packages[0]['id'] ?? null) != ($order['packages'][0]['id'] ?? null);
            // return $cancelled || $tagChanged || $packageLabelChanged;
            return $cancelled || $tagChanged;
        });
    }
}
