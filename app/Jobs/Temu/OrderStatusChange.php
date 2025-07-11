<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\LockableOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OrderStatusChange implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private OutboundOrder $outboundOrder;  // 出库单
    private string $fromState;             // 转换前的状态
    private string $toState;               // 转换到的状态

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
        LockableOrder::STATE_SORTED => 30,          // 分拣完成
        OutboundOrder::STATE_FINISHED => 50,        // 订单完成
    ];

    /**
     * @desc 小包订单状态变更信息推送
     * @param OutboundOrder $outboundOrder
     * @param string $fromState
     * @param string $toState
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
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
        $temuOrderList = TemuQueryBatchOrderList::where('outbound_order_id', $this->outboundOrder->id)->first();
        $batchOrderNo = $temuOrderList->batch_order_no;

        $businessData = [
            'batchOrderNo' => $batchOrderNo,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'orderSnList' => TemuTools::getChangedOrderSn($temuOrderList->split_order_list),
            'orderStatus' => $temuOrderList->status,
            'statusChangeTs' => time()
        ];

        $uri = config('temu.common_uri.order-status-change');
        $request = TemuTools::addRequestCommonParams($businessData, $uri);

        $this->sendRequest($request, [
            'user_id' => $this->outboundOrder->user_id,
            'temu_query_batch_orders_id' => $temuOrderList->batch_id,
            'temu_query_order_lists_id' => $temuOrderList->id,
            'outbound_orders_id' => $this->outboundOrder->id,
            'tracking_number' => $this->outboundOrder->tracking_no,
            'shipping_channel_key' => $this->outboundOrder->shipping_channel_key,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], $uri);
    }
}
