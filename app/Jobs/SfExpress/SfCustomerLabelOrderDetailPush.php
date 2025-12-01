<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfCustomerLabelOrderDetailPush implements ShouldQueue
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
        $this->bulkOutboundOrder = $outboundOrder;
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

        $pushType = config('sf_express.common_service.customer-label-order-detail-push.push_type');
        $service = config('sf_express.common_service.customer-label-order-detail-push.service');
        $uri = config('sf_express.common_service.customer-label-order-detail-push.uri');
        $sfCustomerLabelOrder = $this->bulkOutboundOrder->sfCustomerLabelOrder;

        // 业务数据
        $businessData = [
            'TransactionId'      => SfTools::makeUniqueTransactionId(),
            'CompanyCode'        => $sfCustomerLabelOrder->company_code,
            'WarehouseCode'      => $sfCustomerLabelOrder->warehouse_code,
            'ErpOrder'           => $sfCustomerLabelOrder->erp_order,
            'ShipmentId'         => $sfCustomerLabelOrder->shipment_id,
            'ActualShipDateTime' => now()->toDateTimeString(),
            'Carrier'            => $sfCustomerLabelOrder->carrier,
            'CarrierProduct'     => $sfCustomerLabelOrder->carrier_product,
            'DataStatus'         => 900,
            'Containers'         => $this->formatOrderContainers($sfCustomerLabelOrder),
        ];

        $bodyKey = (string)config('sf_express.common_service.customer-label-order-detail-push.body', 'UploadSaleOrderRequest');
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
            'sf_company_code'            => $sfCustomerLabelOrder->company_code,
            'user_id'                    => $this->bulkOutboundOrder->user_id,
            'outbound_order_id'          => $this->bulkOutboundOrder->id,
            'sf_customer_label_order_id' => $sfCustomerLabelOrder->id,
            'fromState'                  => $this->fromState,
            'toState'                    => $this->toState,
        ], $pushType, $uri);
    }

    /**
     * 格式化订单明细
     *
     * @param  SfCustomerLabelOrder  $sfCustomerLabelOrder
     *
     * @return array
     */
    private function formatOrderContainers(SfCustomerLabelOrder $sfCustomerLabelOrder): array
    {
        $data = [
            'ContainerNo'   => $sfCustomerLabelOrder->waybill_no ?? 'N/A',
            'ContainerType' => '0', // 0 母件 1 子件
            'Weight'        => SfTools::transferWeight($this->bulkOutboundOrder->actual_weight ?? 0.0),
        ];

        $data['Items'] = [
            'Item' => array_map(
                fn($detail) => [
                    'ErpOrderLineNum' => $detail['ErpOrderLineNum'] ?? '',
                    'SkuNo'           => $detail['SkuNo'] ?? '',
                    'ActualQty'       => (int)($detail['ItemQuantity'] ?? 0),
                    'InventoryStatus' => '10', // 10 正品 20 次品
                ],
                $sfCustomerLabelOrder->order_details['OrderDetail'] ?? []
            )
        ];

        return ['Container' => $data];
    }
}
