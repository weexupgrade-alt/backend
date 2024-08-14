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

class OrderShippingInfoPush extends LogService implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;

    private OutboundOrder $outboundOrder;   // 出库单
    private string $fromState;                  // 转换前的状态
    private string $toState;                  // 转换到的状态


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
    //TODO 状态确认
    public const ORDER_STATUS = [

//        OutboundOrder::STATE_DRAFT, //草稿
//        LockableOrder::STATE_CONFIRMING, // 确认中
//        LockableOrder::STATE_ACCOUNTING_INVENTORY, //核算库存中
        LockableOrder::STATE_WAITING_FOR_SORT => 10,//等待分拣
//        LockableOrder::STATE_SORTING, // 分拣中
//        LockableOrder::STATE_SORTED => 30, // 分拣完成
//        OutboundOrder::STATE_UNCHARGED, //未扣费
//        OutboundOrder::STATE_CHARGING, // 扣费中
//        OutboundOrder::STATE_FINISHED => 50, //订单完成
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
        $trackingNumber = $this->outboundOrder->tracking_no;
        $carrierName = $this->outboundOrder->shipping_channel_key;
        $temuOrderList = TemuQueryBatchOrderList::where('outbound_order_id', $this->outboundOrder->id)->first();
        $temuBatchOrder = $temuOrderList->batchOrder;
        $batchOrderNo = $temuBatchOrder->batch_order_no;
        $cwWarehouseCode = Warehouse::find($this->outboundOrder->warehouse_id)->code;

        $businessData = [
            'batchOrderNo' => $batchOrderNo,
            'carrierName' => $carrierName,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwWarehouseCode' => $cwWarehouseCode,
            'cwWarehouseName' => $cwWarehouseCode,
            'orderSnList' => $temuOrderList->split_order_list,
            'shippingTime' => time(),
            'trackingNumber' => $trackingNumber
        ];

        $url = config('temu.test.us.url');
        $uri = config('temu.common_uri.order-shipping-info-push');

        $request = TemuTools::addRequestCommonParams($businessData, $uri);


        $this->sendRequest($url, $uri, $request, [
            'user_id' => $this->outboundOrder->user_id,
            'temu_query_batch_orders' => $temuBatchOrder->id,
            'temu_query_order_lists' => $temuOrderList->id,
            'outbound_orders_id' => $this->outboundOrder->id,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], 'order_shipping_info_push');
    }
}
