<?php

namespace App\Jobs\Temu;

use App\OutboundOrder;
use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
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

class CustomerLabelOrderDeleteStatus implements ShouldQueue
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



    /**
     * 大宗出库单状态信息推送
     * @param OutboundOrder $outboundOrder
     * @param string $fromState
     * @param string $toState
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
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
        $pushType = 'bulk.outbound.order.admin.delete.change.push';
        $temuBulkOrderList = TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $this->bulkOutboundOrder->id)->first();
        $errorMessage = TemuQueryCustomerLabelBatchOrderList::DELETE_REASON_ADMIN_DELETE;
        if (!$temuBulkOrderList) { // 多次请求删除，可能会出现已删除的订单找不到
            return;
        }
        try {
            DB::beginTransaction();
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

            // 飞书推送删除警告
            TemuNotify::temuDeleteOrderWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), new LogicException(Helper::trans('temu.bulk-order-delete-status.with-label', [
                'reason' => TemuQueryCustomerLabelBatchOrderList::DELETE_REASON_ADMIN_DELETE
            ])), $pushType, Feishu::LEVEL_INFO);

            // 删除出库单逻辑层
            $temuBulkOrderList->delete_reason = $errorMessage;
            $temuBulkOrderList->save();
            /** @var TemuQueryCustomerLabelBatchOrder $temuQueryBulkBatchOrder */
            $temuQueryBulkBatchOrder = $temuBulkOrderList->bulkBatchOrder;
            $temuQueryBulkBatchOrder->runEvent('cancel');

            $uri = config('temu.common_uri.order-status-change');
            $request = TemuTools::addRequestCommonParams($businessData, $uri);

            $this->sendRequest($request, [
                'user_id' => $this->bulkOutboundOrder->user_id,
                'temu_query_bulk_batch_orders_id' => $temuBulkOrderList->bulk_batch_id,
                'temu_query_bulk_order_lists_id' => $temuBulkOrderList->id,
                'bulk_outbound_orders_id' => $this->bulkOutboundOrder->id,
                'tracking_number' => $temuQueryBulkBatchOrder->tracking_number,
                'shipping_channel_key' => $temuQueryBulkBatchOrder->carrier_name,
                'fromState' => $this->fromState,
                'toState' => $this->toState,
            ], $pushType);              // 特殊标记
            DB::commit();
        } catch (Throwable $th) {
            DB::rollBack();
            TemuNotify::temuDeleteOrderWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
