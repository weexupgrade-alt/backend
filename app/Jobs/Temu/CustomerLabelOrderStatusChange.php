<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CustomerLabelOrderStatusChange implements ShouldQueue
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


    protected array|null $batchUuidAndUsers;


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

    // 定义状态可以触发这个事件&状态码
    public const ORDER_STATUS = [
        OutboundOrder::STATE_SORTED   => 30,              // 分拣完成
        OutboundOrder::STATE_FINISHED => 50,            // 发货完成
    ];


    /**
     * 大宗出库单状态信息推送
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     * @param  array|null     $batchUuidAndUsers
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->bulkOutboundOrder = $outboundOrder;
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
        $temuBulkOrderList = TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $this->bulkOutboundOrder->id)->first();
        $temuQueryBulkBatchOrder = TemuQueryCustomerLabelBatchOrder::where('id', $temuBulkOrderList->bulk_batch_id)->first();
        $batchOrderNo = $temuQueryBulkBatchOrder->batch_order_no;

        // 这里调整一下不再使用实时状态,避免执行job时状态已经变更导致推送错误
        $orderStatus = match ($this->toState) {
            OutboundOrder::STATE_SORTED => 30,  // 分拣完成状态对应Temu订单状态30
            OutboundOrder::STATE_FINISHED => 50, // 发货完成状态对应Temu订单状态50
            default => null,
        };

        $businessData = [
            'batchOrderNo'   => $batchOrderNo,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'orderSnList'    => TemuTools::getChangedOrderSn($temuBulkOrderList->split_order_list),
            'orderStatus'    => $orderStatus,
            'statusChangeTs' => time()
        ];

        $uri = config('temu.common_uri.order-status-change');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'user_id'                         => $this->bulkOutboundOrder->user_id,
            'temu_query_bulk_batch_orders_id' => $temuBulkOrderList->bulk_batch_id,
            'temu_query_bulk_order_lists_id'  => $temuBulkOrderList->id,
            'bulk_outbound_orders_id'         => $this->bulkOutboundOrder->id,
            'tracking_number'                 => $temuQueryBulkBatchOrder->tracking_number,
            'shipping_channel_key'            => $temuQueryBulkBatchOrder->carrier_name,
            'fromState'                       => $this->fromState,
            'toState'                         => $this->toState,
        ], 'bulk.' . $uri);              // 日志标记区分大宗订单状态变更
    }
}
