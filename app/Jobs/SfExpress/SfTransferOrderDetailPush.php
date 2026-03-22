<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfTransferOrderDetailPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private OutboundOrder $outboundOrder;
    private string $fromState;
    private string $toState;

    // 出库明细  DataStatus固定传900
    // 装箱明细  DataStatus固定传700
    // 复核明细  DataStatus固定传650
    private ?array $batchUuidAndUsers;

    /**
     * 3.14 出库明细回传接口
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

        $pushType = config('sf_express.common_service.transfer-order-detail-push.push_type');
        $service = config('sf_express.common_service.transfer-order-detail-push.service');
        $uri = config('sf_express.common_service.transfer-order-detail-push.uri');
        $sfTransferOrder = $this->outboundOrder->sfTransferOrder;

        // 业务数据
        $businessData = [
            'TransactionId'      => SfTools::makeUniqueTransactionId(),
            'CompanyCode'        => $sfTransferOrder->company_code,
            'WarehouseCode'      => $sfTransferOrder->warehouse_code,
            'ErpOrder'           => $sfTransferOrder->erp_order,
            'ShipmentId'         => $sfTransferOrder->shipment_id,
            'ActualShipDateTime' => now()->toDateTimeString(),
            'Carrier'            => $sfTransferOrder->carrier,
            'CarrierProduct'     => $sfTransferOrder->carrier_product,
            'DataStatus'         => 900,
            'Containers'         => $this->formatOrderContainers($sfTransferOrder),
        ];

        $bodyKey = (string)config('sf_express.common_service.transfer-order-detail-push.body', 'UploadSaleOrderRequest');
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

    /**
     * 格式化订单明细
     *
     * @param  SfTransferOrder  $sfTransferOrder
     *
     * @return array
     */
    private function formatOrderContainers(SfTransferOrder $sfTransferOrder): array
    {
        $data = [
            'ContainerNo'   => $sfTransferOrder->waybill_no ?? 'N/A',
            'ContainerType' => '0', // 0 母件 1 子件
            'Weight'        => SfTools::transferWeight($this->outboundOrder->actual_weight ?? 0.0), // TODO 自提类型订单的重量可能需要重新处理看顺丰意思
        ];

        $data['Items'] = [
            'Item' => array_map(
                fn($detail) => [
                    'ErpOrderLineNum' => $detail['ErpOrderLineNum'] ?? '',
                    'SkuNo'           => $detail['SkuNo'] ?? '',
                    'ActualQty'       => (int)($detail['ItemQuantity'] ?? 0),
                    'InventoryStatus' => '10', // 10 正品 20 次品
                ],
                $sfTransferOrder->order_details['OrderDetail'] ?? []
            )
        ];

        return ['Container' => $data];
    }
}
