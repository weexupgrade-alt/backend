<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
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

class OrderCancelStatus implements ShouldQueue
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

    /**
     * @desc 小包订单状态变更信息推送
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     * @param  array|null     $batchUuidAndUsers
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
     * @throws LogicException|Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $pushType = 'outbound.order.rollback.status.change.push';
        // 加一个判定, 如果在推送之前这个单被取消了, 那么就不执行了
        if (OutboundOrder::onlyTrashed()->find($this->outboundOrder->id)) {
            return;
        }
        try {
            DB::beginTransaction();
            $temuOrderList = TemuQueryBatchOrderList::where('outbound_order_id', $this->outboundOrder->id)->first();
            $errorMessage = TemuQueryBatchOrderList::DELETE_REASON_SYSTEM_ROLLBACK;

            $businessData = [
                'batchOrderNo' => $temuOrderList->batch_order_no,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
                'orderSnList' => TemuTools::getChangedOrderSn($temuOrderList->split_order_list),
                'orderStatus' => 99,
                'statusChangeTs' => time(),
                'failCode' => '',
                'failReason' => $errorMessage
            ];

            // 飞书推送警告
            TemuNotify::temuConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), new LogicException(Helper::trans('temu.order-cancel-status.system-rollback', [
                'reason' => TemuQueryBatchOrderList::DELETE_REASON_SYSTEM_ROLLBACK
            ])), $pushType);

            // 删除出库单逻辑层
            $temuOrderList->delete_reason = $errorMessage;
            $temuOrderList->save();
            $temuQueryBatchOrder = $temuOrderList->batchOrder;
            $temuQueryBatchOrder->runEvent('cancel');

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
            ], $pushType);  // 特殊标记
            DB::commit();
        } catch (Throwable $th) {
            DB::rollBack();
            TemuNotify::temuConfirmWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
