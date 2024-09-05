<?php

namespace App\Jobs\Temu;

use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\LockableOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OrderShippingInfoPush implements ShouldQueue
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


    /*
    10 => '接单成功',
    20 => '组波成功',
    30 => '拣货完成',
    40 => '打包完成',
    50 => '发货完成',
    55 => '订单取消接单成功（异步）',
    60 => '订单取消成功',
    70 => '订单取消失败',
    99 => '订单异常（带原因）'
    */

    // 定义那个状态可以触发这个事件
    public const ORDER_STATUS = [
        LockableOrder::STATE_WAITING_FOR_SORT
    ];


    /**
     * 小包单发运信息推送
     * @param OutboundOrder $outboundOrder
     * @param string $fromState
     * @param string $toState
     * @return void
     * 4.3 合作仓推送订单发运信息
     * bg.certified.warehouse.order.shippingInfo.push
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState)
    {
        $this->outboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $trackingNumber = $this->outboundOrder->tracking_no;    // TODO 确认下如果这一状态还没获取到物流单号，是否需要抛出异常
        $carrierName = $this->outboundOrder->shipping_channel_key;
        $temuOrderList = TemuQueryBatchOrderList::where('outbound_order_id', $this->outboundOrder->id)->first();
        $temuBatchOrder = $temuOrderList->batchOrder;
        $batchOrderNo = $temuBatchOrder->batch_order_no;
        $cwWarehouseCode = Warehouse::find($this->outboundOrder->warehouse_id)->code;

        $orderSnList = collect($temuOrderList->split_order_list)
            ->flatMap(fn($items) => collect($items)->pluck('orderSn'))
            ->unique()
            ->values()
            ->all();


        $businessData = [
            'batchOrderNo' => $batchOrderNo,
            'carrierName' => $carrierName,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwWarehouseCode' => $cwWarehouseCode,
            'cwWarehouseName' => $cwWarehouseCode,
            'orderSnList' => $orderSnList,
            'shippingTime' => time(),
            'trackingNumber' => $trackingNumber
        ];

        $uri = config('temu.common_uri.order-shipping-info-push');

        $request = TemuTools::addRequestCommonParams($businessData, $uri);


        $this->sendRequest($uri, $request, [
            'user_id' => $this->outboundOrder->user_id,
            'temu_query_batch_orders' => $temuBatchOrder->id,
            'temu_query_order_lists' => $temuOrderList->id,
            'outbound_orders_id' => $this->outboundOrder->id,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], 'order_shipping_info_push');
    }
}
