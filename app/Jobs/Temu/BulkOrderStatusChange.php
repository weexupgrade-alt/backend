<?php

namespace App\Jobs\Temu;

use App\BulkOutboundOrder;
use App\Helper;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class BulkOrderStatusChange implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;


    private BulkOutboundOrder $bulkOutboundOrder;       // 大宗出库单
    private string $state;                              // 转换到的状态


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

//        BulkOutboundOrder::STATE_DRAFT,
//        LockableOrder::STATE_CONFIRMING,
//        LockableOrder::STATE_ACCOUNTING_INVENTORY, //核算库存中
//        LockableOrder::STATE_WAITING_FOR_SORT, //等待分拣
//        LockableOrder::STATE_SORTING, // 分拣中
//        LockableOrder::STATE_SORTED, // 分拣完成
        BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX => 10, // 等待分箱
//        BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
//        BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
//        BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
        BulkOutboundOrder::STATE_WAITING_FOR_SHIP => 30, // 等待发货
//        BulkOutboundOrder::STATE_UNCHARGED,
//        BulkOutboundOrder::STATE_CHARGING,
        BulkOutboundOrder::STATE_FINISHED => 50, // 订单完成
    ];



    /**
     * 大宗出库单状态信息推送
     * @param BulkOutboundOrder $outboundOrder
     * @param string $state
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
     */
    public function __construct(BulkOutboundOrder $outboundOrder, string $state)
    {
        $this->bulkOutboundOrder = $outboundOrder;
        $this->state = $state;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $temuBulkOrderList = TemuQueryBulkBatchOrderList::where('bulk_outbound_order_id', $this->bulkOutboundOrder->id)->first();
        $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::where('id', $temuBulkOrderList->bulk_batch_id)->first();
        $trackingNumber = $temuQueryBulkBatchOrder->tracking_number;
        $carrierName = $temuQueryBulkBatchOrder->carrier_name;
        $batchOrderNo = $temuQueryBulkBatchOrder->batch_order_no;

        $businessData = [
            'batchOrderNo' => $batchOrderNo,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'orderSnList' => $temuBulkOrderList->split_order_list,
            'orderStatus' => self::ORDER_STATUS[$this->state],
//            'failCode' => '',
//            'failReason' => '',
        ];

        $url = config('temu.url');
        $uri = config('temu.common_uri.order-status-change');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post($url . '/' . $uri, $request);

        // 记录日志
        $response->onError(function ($response) use ($request, $trackingNumber, $carrierName, $temuQueryBulkBatchOrder, $temuBulkOrderList) {
            Helper::writeLog('bulk_order_status_change_push_error', [
                'user_id' => $this->bulkOutboundOrder->user_id,
                'bulk_outbound_order_id' => $this->bulkOutboundOrder->id,
                'tracking_number' => $trackingNumber,
                'shipping_channel_key' => $carrierName,
                'temu_query_bulk_batch_order' => $temuQueryBulkBatchOrder->toArray(),
                'temu_bulk_outbound_order_list' => $temuBulkOrderList->toArray(),
                'state' => $this->state,
                'request' => $request,
                'response' => $response->body()->getContents(),
            ]);
        });
    }
}
