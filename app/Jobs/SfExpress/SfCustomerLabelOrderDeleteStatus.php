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

class SfCustomerLabelOrderDeleteStatus implements ShouldQueue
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

    public function __construct(OutboundOrder $outboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->bulkOutboundOrder = $outboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * @throws Throwable
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        $sfCustomerLabelOrder = SfCustomerLabelOrder::where('outbound_order_id', $this->bulkOutboundOrder->id)->first();

        if (!$sfCustomerLabelOrder) {
            return;
        }

        $msg = SfCustomerLabelOrder::DELETE_REASON_ADMIN_DELETE;
        $uri = config('sf_express.common_service.customer-label-order-delete-status.uri');
        $service = config('sf_express.common_service.customer-label-order-delete-status.service');
        $pushType = 'sf-customer-label-order-admin-delete-status';

        try {
            DB::beginTransaction();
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
                        'cancelReason'  => $msg //取消原因
                    ]
                ]
            ];

            // @codingStandardsIgnoreStart
            // 飞书推送删除警告
            SfNotify::sfDeleteOrderWarn(
                json_encode($businessData, JSON_UNESCAPED_UNICODE),
                new LogicException('顺丰合作仓出库单删除通知: 出库单号 ' . $this->bulkOutboundOrder->id . ' 删除原因: ' . $msg),
                $pushType,
                Feishu::LEVEL_INFO
            );
            // @codingStandardsIgnoreEnd

            // 删除出库单逻辑层
            $sfCustomerLabelOrder->delete_reason = $msg;
            $sfCustomerLabelOrder->save();
            $sfCustomerLabelOrder->runEvent('cancel');
            // 这里先提交事务 因为顺丰会有回调请求过来 这里先提交事务删除成功以后再发送请求
            DB::commit();
            $this->sendRequestJson($businessData, [
                'push_type'                  => $pushType,
                'service'                    => $service,
                'bulk_outbound_orders_id'    => $this->bulkOutboundOrder->id,
                'sf_customer_label_order_id' => $sfCustomerLabelOrder->id,
                'user_id'                    => $this->bulkOutboundOrder->user_id,
                'sf_company_code'            => $sfCustomerLabelOrder->company_code,
                'from_state'                 => $this->fromState,
                'to_state'                   => $this->toState,
            ], $pushType, $uri);
        } catch (Throwable $th) {
            DB::rollBack();
            SfNotify::sfDeleteOrderWarn(json_encode($businessData ?? [], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
