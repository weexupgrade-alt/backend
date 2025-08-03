<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

// @codingStandardsIgnoreStart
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

    // 定义那个状态可以触发这个事件
    public const ORDER_STATUS = [
        OutboundOrder::STATE_WAITING_FOR_SORT     // 由于runEvent('confirm'),由于监听全局事件一直在事件递归，所以状态最后变化，但是事件最先执行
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
        // 加强校验：只有一件代发才推送
        if (!$this->outboundOrder->isSmallOrder()) {
            return;
        }

        // 加一个判定, 如果在推送之前这个单被取消了, 那么就不推送了发运信息了
        if (OutboundOrder::onlyTrashed()->find($this->outboundOrder->id)) {
            $this->saveUnPushedLog([
                'push_type' => config('temu.common_uri.order-shipping-info-push'),
                'un_pushed_reason' => '订单已取消',
                'user_id' => $this->outboundOrder->user_id,
                'outbound_order_id' => $this->outboundOrder->id,
                'tracking_no' => $this->outboundOrder->tracking_no,
                'fromState' => $this->fromState,
                'toState' => $this->toState
            ]);
            return;
        }

        // 测试环境临时调整 UPS_GRD 的追踪号
        if (config('temu.env') !== 'production' && $this->outboundOrder->shipping_channel_key == 'UPS_GRD') {
            $trackingNumber = intval(microtime(true) * 10000);
            $this->outboundOrder->tracking_no = (string) $trackingNumber;
            $this->outboundOrder->save();
        }
        $trackingNumber = $this->outboundOrder->tracking_no;    // 在确认小包单的时候会判断物流单号是否存在，那个时候如果没物流单号会推 99 状态 后续如果有新加物流渠道，需要在这里加判断
        $carrierName = config('temu.carrier_map')[$this->outboundOrder->shipping_channel_key];
        $temuOrderList = TemuQueryBatchOrderList::where('outbound_order_id', $this->outboundOrder->id)->first();
        $batchOrderNo = $temuOrderList->batch_order_no;
        $orderSnList = TemuTools::getChangedOrderSn($temuOrderList->split_order_list);

        $businessData = [
            'batchOrderNo' => $batchOrderNo,
            'carrierName' => $carrierName,
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwProviderName' => config('temu.cw_provider_name'),
            'orderSnList' => $orderSnList,
            'shippingTime' => time(),
            'trackingNumber' => $trackingNumber
        ];

        $uri = config('temu.common_uri.order-shipping-info-push');

        $request = TemuTools::addRequestCommonParams($businessData, $uri);


        $this->sendRequest($request, [
            'user_id' => $this->outboundOrder->user_id,
            'temu_query_batch_orders_id' => $temuOrderList->batch_id,
            'temu_query_order_lists_id' => $temuOrderList->id,
            'outbound_orders_id' => $this->outboundOrder->id,
            'fromState' => $this->fromState,
            'toState' => $this->toState,
        ], $uri);
    }
}
// @codingStandardsIgnoreEnd
