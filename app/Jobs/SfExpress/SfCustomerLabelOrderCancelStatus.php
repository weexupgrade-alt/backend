<?php

namespace App\Jobs\SfExpress;

use App\Exceptions\LogicException;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\Notify\TemuNotify;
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
    /** @phpstan-ignore-next-line */
    private string $fromState;
    /** @phpstan-ignore-next-line */
    private string $toState;

    /**
     * 3.15 出库单状态回传接口
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  string         $fromState
     * @param  string         $toState
     */
    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState)
    {
        $this->bulkOutboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws Throwable
     */
    public function handle(): void
    {
        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (OutboundOrder::onlyTrashed()->find($this->bulkOutboundOrder->id)) {
            return;
        }

        $pushType = 'customer-label-order-system-rollback';
        // $service = config('sf_express.common_service.customer-label-order-status-change.service');
        // $uri = config('sf_express.common_service.customer-label-order-status-change.uri');
        $sfCustomerLabelOrder = $this->bulkOutboundOrder->sfCustomerLabelOrder;

        try {
            DB::beginTransaction();

            $errorMessage = SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK;
            // 业务数据（供日志/告警使用）
            $businessData = [
                'TransactionId' => SfTools::makeUniqueTransactionId(),
                'CompanyCode'   => $sfCustomerLabelOrder->company_code,
                'WarehouseCode' => $sfCustomerLabelOrder->warehouse_code,
                'ErpOrder'      => $sfCustomerLabelOrder->erp_order,
                'ShipmentId'    => $sfCustomerLabelOrder->shipment_id,
                'ProcessTime'   => now()->toDateTimeString(),
                'DataStatus'    => 99
            ];

            // 先落库，确保即使告警失败也不会回滚业务字段
            $sfCustomerLabelOrder->abnormal_reason = $errorMessage;
            $sfCustomerLabelOrder->save();
            // 回滚下顺丰抽象层订单状态
            $sfCustomerLabelOrder->runEvent('confirm_fail');

            DB::commit();

            // 数据提交后再做告警，避免外部告警失败导致事务回滚
            try {
                SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), new LogicException('With label: ' . $errorMessage), $pushType);
            } catch (Throwable $notifyEx) {
                // 告警失败不影响主流程
            }

            // 删除出库单逻辑层
            // $sfCustomerLabelOrder->delete_reason = $errorMessage;
            // $sfCustomerLabelOrder->save();
            // $sfCustomerLabelOrder->runEvent('cancel');

            // $xml = SfTools::arrayToXml(
            //     [
            //         'Request' => [
            //             '_attr' => ['service' => $service],
            //             'Head'  => [
            //                 'AccessCode' => SfTools::getSfAccessCode(),
            //                 'Checkword'  => SfTools::getSfCheckWord(),
            //             ],
            //             'Body'  => [
            //                 config('sf_express.common_service.customer-label-order-status-change.body') => [
            //                     'SysCode'    => SfTools::getSfSysCode(),
            //                     'SaleOrders' => [
            //                         'SaleOrder' => $businessData
            //                     ]
            //                 ]
            //             ]
            //         ]
            //     ]
            // );
            //
            // // 最终请求参数
            // $request = [
            //     'logistics_interface' => $xml,
            //     'sys_code'            => SfTools::getSfSysCode(),
            //     'data_digest'         => SfTools::makeSign($xml)
            // ];
            //
            // // 发送请求
            // $this->sendRequest($request, [
            //     'sf_company_code'            => $sfCustomerLabelOrder->company_code,
            //     'user_id'                    => $this->bulkOutboundOrder->user_id,
            //     'outbound_order_id'          => $this->bulkOutboundOrder->id,
            //     'sf_customer_label_order_id' => $sfCustomerLabelOrder->id,
            //     'fromState'                  => $this->fromState,
            //     'toState'                    => $this->toState,
            // ], $pushType, $uri);
        } catch (Throwable $th) {
            DB::rollBack();
            TemuNotify::temuConfirmWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
