<?php

namespace App\Jobs\Temu;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class BulkOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private TemuQueryBulkBatchOrderList $orderList;

    /**
     * @desc 大宗出库订单状态确认及错误信息推送
     * @param TemuQueryBulkBatchOrderList $orderList
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
     */
    public function __construct(TemuQueryBulkBatchOrderList $orderList)
    {
        $this->orderList = $orderList;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException
     */
    public function handle(): void
    {
        $temuBulkOrderList = $this->orderList;
        /** @var BulkOutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = $temuBulkOrderList->bulkOutboundOrder;

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map->sum('count');
                $inSufficientCommodities = $commodityNeeds->filter(function ($needCount, $commodityId) use ($bulkOutboundOrder) {
                    $commodity = BulkCommodity::find($commodityId);
                    list($availableCount) = $commodity->getAvailableCount($bulkOutboundOrder->warehouse_id);
                    return $needCount > $availableCount;
                })->map(function ($needCount, $commodityId) {
                    $commodity = BulkCommodity::find($commodityId);
                    return "cwSkuCode：$commodity->SKU, needCount：$needCount, available：$commodity->availableCount";
                })->values()->all();

                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(implode(';', $inSufficientCommodities));
                }
                $bulkOutboundOrder->runEvent('to_lock_and_sort');
            });
        } catch (\Exception $th) {
            // 小包出库单确认失败
            $errorMessage = $th->getMessage();
            $businessData = [
                'batchOrderNo' => $temuBulkOrderList->batch_order_no,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
                'orderSnList' => TemuTools::getChangedOrderSn($temuBulkOrderList->split_order_list),
                'orderStatus' => 99,
                'statusChangeTs' => time(),
                'failCode' => '',
                'failReason' => $errorMessage
            ];

            $pushType = 'bulk.confirm.fail.outbound.order.status.change.push';
            // 飞书推送警告
            TemuNotify::temuConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);

            // 删除出库单逻辑层
            $temuBulkOrderList->delete_reason = TemuQueryBulkBatchOrderList::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $temuBulkOrderList->save();
            /** @var TemuQueryBulkBatchOrder $temuQueryBulkBatchOrder */
            $temuQueryBulkBatchOrder = $temuBulkOrderList->bulkBatchOrder;
            $temuQueryBulkBatchOrder->runEvent('cancel');

            $uri = config('temu.common_uri.order-status-change');
            $request = TemuTools::addRequestCommonParams($businessData, $uri);

            $this->sendRequest($request, [
                'user_id' => $bulkOutboundOrder->user_id,
                'temu_query_bulk_batch_orders_id' => $temuBulkOrderList->bulk_batch_id,
                'temu_query_bulk_order_lists_id' => $temuBulkOrderList->id,
                'bulk_outbound_orders_id' => $bulkOutboundOrder->id,
                'tracking_number' => $temuQueryBulkBatchOrder->tracking_number,
                'shipping_channel_key' => $temuQueryBulkBatchOrder->carrier_name
            ], $pushType);  // 特殊标记
        }
    }
}
