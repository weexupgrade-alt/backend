<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class CustomerLabelOrderCancelStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;


    protected array|null $batchUuidAndUsers;       // 大宗出库单
    private OutboundOrder $bulkOutboundOrder;                          // 转换前的状态
    private string $fromState;                            // 转换到的状态
    private string $toState;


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
     * @throws LogicException|Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $pushType = 'bulk.outbound.order.rollback.status.change.push';
        // 加一个判定, 如果在推送之前这个单被取消了, 那么就不执行了
        if (OutboundOrder::onlyTrashed()->find($this->bulkOutboundOrder->id)) {
            return;
        }
        try {
            DB::beginTransaction();
            $temuBulkOrderList = TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $this->bulkOutboundOrder->id)->first();
            $errorMessage = TemuQueryCustomerLabelBatchOrderList::DELETE_REASON_SYSTEM_ROLLBACK;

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

            // 飞书推送警告
            TemuNotify::temuConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), new LogicException(Helper::trans('bulk-order-cancel-status.handle.with-label-exception', [
                'reason' => TemuQueryCustomerLabelBatchOrderList::DELETE_REASON_SYSTEM_ROLLBACK
            ])), $pushType);

            // 删除出库单逻辑层
            $temuBulkOrderList->delete_reason = $errorMessage;
            $temuBulkOrderList->save();
            /** @var TemuQueryCustomerLabelBatchOrder $temuQueryBulkBatchOrder */
            $temuQueryBulkBatchOrder = $temuBulkOrderList->bulkBatchOrder;
            $temuQueryBulkBatchOrder->runEvent('cancel');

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
            ], $pushType);              // 特殊标记
            DB::commit();
        } catch (Throwable $th) {
            DB::rollBack();
            TemuNotify::temuConfirmWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
