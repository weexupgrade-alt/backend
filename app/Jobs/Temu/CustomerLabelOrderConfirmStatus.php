<?php

namespace App\Jobs\Temu;

use App\Commodity;
use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class CustomerLabelOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private TemuQueryCustomerLabelBatchOrderList $orderList;


    protected array|null $batchUuidAndUsers;
    private TemuQueryBulkBatchOrderList $orderList;

    /**
     * @desc 大宗出库订单状态确认及错误信息推送
     *
     * @param  TemuQueryCustomerLabelBatchOrderList  $orderList
     * @param  array|null                   $batchUuidAndUsers
     */
    public function __construct(TemuQueryCustomerLabelBatchOrderList $orderList, array|null $batchUuidAndUsers = null)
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
        if (TemuQueryBulkBatchOrderList::onlyTrashed()->find($this->orderList->id)) {
            return;
        }

        $temuBulkOrderList = $this->orderList;
        /** @var OutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = $temuBulkOrderList->bulkOutboundOrder;
        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(function ($items) {
                    return $items->sum('count');
                });
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($bulkOutboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(Helper::trans("exceptions.common.message", ['message' => implode(';', $inSufficientCommodities)]));
                }
                $bulkOutboundOrder->runEvent('confirming');
            });
        } catch (Throwable $th) {
            // 小包出库单确认失败
            $errorMessage = $th->getMessage();
            $businessData = [
                'batchOrderNo'   => $temuBulkOrderList->batch_order_no,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
                'orderSnList'    => TemuTools::getChangedOrderSn($temuBulkOrderList->split_order_list),
                'orderStatus'    => 99,
                'statusChangeTs' => time(),
                'failCode'       => '',
                'failReason'     => $errorMessage
            ];

            $pushType = 'bulk.confirm.fail.outbound.order.status.change.push';
            // 飞书推送警告
            TemuNotify::temuConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);

            // 删除出库单逻辑层
            $temuBulkOrderList->delete_reason = TemuQueryCustomerLabelBatchOrderList::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $temuBulkOrderList->save();
            /** @var TemuQueryCustomerLabelBatchOrder $temuQueryBulkBatchOrder */
            $temuQueryBulkBatchOrder = $temuBulkOrderList->bulkBatchOrder;
            $temuQueryBulkBatchOrder->runEvent('cancel');

            $uri = config('temu.common_uri.order-status-change');
            $request = TemuTools::addRequestCommonParams($businessData, $uri);

            $this->sendRequest($request, [
                'user_id'                         => $bulkOutboundOrder->user_id,
                'temu_query_bulk_batch_orders_id' => $temuBulkOrderList->bulk_batch_id,
                'temu_query_bulk_order_lists_id'  => $temuBulkOrderList->id,
                'bulk_outbound_orders_id'         => $bulkOutboundOrder->id,
                'tracking_number'                 => $temuQueryBulkBatchOrder->tracking_number,
                'shipping_channel_key'            => $temuQueryBulkBatchOrder->carrier_name
            ], $pushType);  // 特殊标记
        }
    }
}
