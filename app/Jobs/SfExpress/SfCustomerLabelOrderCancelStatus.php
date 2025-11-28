<?php

namespace App\Jobs\SfExpress;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SfCustomerLabelOrderCancelStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private OutboundOrder $bulkOutboundOrder;
    private string $fromState;
    private string $toState;
    private ?array $batchUuidAndUsers;

    /**
     * 3.15 出库单状态回传接口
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
     * @throws Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (OutboundOrder::onlyTrashed()->find($this->bulkOutboundOrder->id)) {
            return;
        }

        $pushType = 'customer-label-order-system-rollback';
        $uri = config('sf_express.common_service.customer-label-order-delete-status.uri');
        $service = config('sf_express.common_service.customer-label-order-delete-status.service');
        $sfCustomerLabelOrder = $this->bulkOutboundOrder->sfCustomerLabelOrder;

        try {
            DB::beginTransaction();
            $errorMessage = SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK;
            // 业务数据
            $businessData = [
                'serviceCode' => $service,
                'requestId'   => SfTools::makeUniqueTransactionId(),
                'requestData' => [
                    'companyCode'        => $sfCustomerLabelOrder->company_code,
                    'portalFunctionType' => 'ISCO_ORDER_CANCEL',
                    'inputData'          => [
                        'customerCode'  => $sfCustomerLabelOrder->company_code, //客户编码
                        'warehouseCode' => $sfCustomerLabelOrder->warehouse_code, //仓库编码
                        'erpNo'         => $sfCustomerLabelOrder->erp_order, //出库单 erpNo
                        'cancelReason'  => $errorMessage //取消原因
                    ]
                ]
            ];

            // 飞书告警
            SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), new LogicException('With label: ' . $errorMessage), $pushType);

            // 删除sf订单 && 标记删除原因 && 删除至美通订单
            $sfCustomerLabelOrder->abnormal_reason = $errorMessage;
            $sfCustomerLabelOrder->delete_reason = $errorMessage;
            $sfCustomerLabelOrder->save();
            $sfCustomerLabelOrder->runEvent('cancel');
            // 这里先提交事务 因为顺丰会有回调请求过来 这里先提交事务删除成功以后再发送请求
            DB::commit();
            // 发送请求
            $this->sendRequestJson($businessData, [
                'push_type'                  => $pushType,
                'sf_company_code'            => $sfCustomerLabelOrder->company_code,
                'user_id'                    => $this->bulkOutboundOrder->user_id,
                'outbound_order_id'          => $this->bulkOutboundOrder->id,
                'sf_customer_label_order_id' => $sfCustomerLabelOrder->id,
                'fromState'                  => $this->fromState,
                'toState'                    => $this->toState,
            ], $pushType, $uri);
        } catch (Throwable $th) {
            DB::rollBack();
            SfNotify::sfConfirmWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
