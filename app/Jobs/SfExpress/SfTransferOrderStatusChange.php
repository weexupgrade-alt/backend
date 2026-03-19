<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfTransferOrderStatusChange implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    // 定义状态可以触发这个事件&状态码
    // 300  等待拣货
    // 500  拣货完成
    // 650  复核完成
    // 700  打包完成
    // 900  出库完成
    public const ORDER_STATUS = [
        ShippingOrder::STATE_FINISHED => 900,            // 发货完成
    ];

    private OutboundOrder $outboundOrder;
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

        $pushType = config('sf_express.common_service.transfer-order-status-change.push_type');
        $service = config('sf_express.common_service.transfer-order-status-change.service');
        $uri = config('sf_express.common_service.transfer-order-status-change.uri');
        $sfTransferOrder = $this->outboundOrder->sfTransferOrder;

        // 业务数据
        $businessData = [
            'TransactionId' => SfTools::makeUniqueTransactionId(),
            'CompanyCode'   => $sfTransferOrder->company_code,
            'WarehouseCode' => $sfTransferOrder->warehouse_code,
            'ErpOrder'      => $sfTransferOrder->erp_order,
            'ShipmentId'    => $sfTransferOrder->shipment_id,
            'ProcessTime'   => now()->toDateTimeString(),
            'DataStatus'    => $sfTransferOrder->status
        ];

        $bodyKey = (string)config('sf_express.common_service.transfer-order-status-change.body', 'UploadOrderStatusRequest');
        // 构建顺丰xml请求参数
        $xml = SfTools::arrayToXml(
            [
                'Request' => [
                    '_attr' => ['service' => $service],
                    'Head'  => [
                        'AccessCode' => SfTools::getSfAccessCode(),
                        'Checkword'  => SfTools::getSfCheckWord(),
                    ],
                    'Body'  => [
                        $bodyKey => [
                            'SysCode'    => SfTools::getSfSysCode(),
                            'SaleOrders' => [
                                'SaleOrder' => $businessData
                            ]
                        ]
                    ]
                ]
            ]
        );

        // 最终请求参数
        $request = [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];

        // 发送请求
        $this->sendRequest($request, [
            'sf_company_code'      => $sfTransferOrder->company_code,
            'user_id'              => $this->outboundOrder->user_id,
            'outbound_order_id'    => $this->outboundOrder->id,
            'sf_transfer_order_id' => $sfTransferOrder->id,
            'fromState'            => $this->fromState,
            'toState'              => $this->toState,
        ], $pushType, $uri);
    }
}
