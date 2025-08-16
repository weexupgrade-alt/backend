<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Helper;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    protected array|null $batchUuidAndUsers;
    private TemuQueryBatchOrderList $orderList;

    /**
     * @desc 小包出库订单状态确认及错误信息推送
     *
     * @param  TemuQueryBatchOrderList  $orderList
     * @param  array|null               $batchUuidAndUsers
     */
    public function __construct(TemuQueryBatchOrderList $orderList, array|null $batchUuidAndUsers = null)
    {
        $this->orderList = $orderList;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (TemuQueryBatchOrderList::onlyTrashed()->find($this->orderList->id)) {
            return;
        }

        $temuOrderList = $this->orderList;
        /** @var OutboundOrder $outboundOrder */
        $outboundOrder = $temuOrderList->outboundOrder;
        try {
            DB::transaction(function () use ($outboundOrder) {
                // 检查库存是否足够
                $orderItems = $outboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(function ($items) {
                    return $items->sum('count');
                });
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($outboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(Helper::trans("exceptions.common.message", ['message' => implode(';', $inSufficientCommodities)]));
                }
                $outboundOrder->runEvent("confirming");
            });
        } catch (Throwable $th) {
            // 小包出库单确认失败
            $errorMessage = $th->getMessage();
            $businessData = [
                'batchOrderNo'   => $temuOrderList->batch_order_no,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
                'orderSnList'    => TemuTools::getChangedOrderSn($temuOrderList->split_order_list),
                'orderStatus'    => 99,
                'statusChangeTs' => time(),
                'failCode'       => '',
                'failReason'     => $errorMessage
            ];

            $pushType = 'confirm.fail.outbound.order.status.change.push';
            // 飞书推送警告
            TemuNotify::temuConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);

            // 删除出库单逻辑层
            $temuOrderList->delete_reason = TemuQueryBatchOrderList::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $temuOrderList->save();
            $temuQueryBatchOrder = $temuOrderList->batchOrder;
            $temuQueryBatchOrder->runEvent('cancel');

            $uri = config('temu.common_uri.order-status-change');
            $request = TemuTools::addRequestCommonParams($businessData, $uri);

            $this->sendRequest($request, [
                'user_id'                    => $outboundOrder->user_id,
                'temu_query_batch_orders_id' => $temuOrderList->batch_id,
                'temu_query_order_lists_id'  => $temuOrderList->id,
                'outbound_orders_id'         => $outboundOrder->id,
                'error_msg'                  => $errorMessage,
            ], $pushType);  // 特殊标记
        }
    }
}
