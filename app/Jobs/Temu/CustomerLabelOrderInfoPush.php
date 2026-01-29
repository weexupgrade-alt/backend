<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CustomerLabelOrderInfoPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private OutboundOrder $outboundOrder;   // 出库单
    private string $fromState;              // 转换前的状态
    private string $toState;                // 转换到的状态

    protected array|null $batchUuidAndUsers;

    /**
     * 三方面单出库单信息推送
     * @param OutboundOrder $outboundOrder
     * @param string $fromState
     * @param string $toState
     * @return void
     * 4.7 出库单信息推送
     * bg.certified.warehouse.outbound.order.info.push
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->outboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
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
        // 加强校验：一件代发订单不推送
        if ($this->outboundOrder->isSmallOrder()) {
            return;
        }

        $trackingNumber = $this->outboundOrder->tracking_no ?? '';
        $carrierName = data_get(config('temu.carrier_map'), $this->outboundOrder->shipping_channel_key ?? '', '');
        $temuOrderList = TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $this->outboundOrder->id)->first();
        $temuBatchOrder = $temuOrderList->bulkBatchOrder;

        $businessData = [
            'statusChangeTime' => $temuOrderList->updated_at->timestamp,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'trackingNumber' => $trackingNumber,
            'carrierName' => $carrierName,
            'wmsOrderSn' => $this->outboundOrder->orderId,
            'cwWarehouseCode' => $temuBatchOrder->cw_warehouse_code ?? '',
            'cwWarehouseName' => $temuBatchOrder->cw_warehouse_name ??  '',
            'cwWarehouseRegion' => $temuBatchOrder->cw_warehouse_region_code ?? '',
            'cwWarehouseCity' => '',
            'cwWarehouseAddress' => '',
            'receiveTime' => $temuOrderList->created_at->timestamp,
            'shippingTime' => $temuOrderList->updated_at->timestamp,
            'tailShippingMode' => 1,
            'logisticsProduct' => data_get($temuBatchOrder->logistics_product_list, '0', ''),
            'packageLength' => $this->outboundOrder->length,
            'packageWidth' => $this->outboundOrder->width,
            'packageHeight' => $this->outboundOrder->height,
            'packageWeight' => $this->outboundOrder->weight,
            // 'orderStatus' => $temuBatchOrder->status,
            // 25-11-27 改动，整理skuInfoList返回结构
//            'skuInfoList' => collect($temuOrderList->split_order_list)->flatMap(fn ($items) => $items)->toArray(),
            'skuInfoList' => collect($temuOrderList->split_order_list)->flatten(1)->map(fn ($item) => [
                'orderSn' => $item['orderSn'],
                'cwSkuCode' => $item['cwSkuCode'],
                'quantity' => $item['qty'],
            ])->all(),
        ];

        $uri = config('temu.common_uri.outbound-order-info-push');

        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'user_id' => $this->outboundOrder->user_id,
            'temu_query_bulk_batch_orders_id' => $temuOrderList->batch_id, /** @phpstan-ignore-line */
            'temu_query_bulk_order_lists_id' => $temuOrderList->id,
            'bulk_outbound_orders_id' => $this->outboundOrder->id,
            'tracking_number' => $temuBatchOrder->tracking_number,
            'shipping_channel_key' => $temuBatchOrder->carrier_name,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], 'bulk.' . $uri); // 日志标记区分大宗订单状态变更
    }
}
