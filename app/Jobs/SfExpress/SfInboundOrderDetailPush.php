<?php

namespace App\Jobs\SfExpress;

use App\InboundOrder;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SfInboundOrderDetailPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;

    private InboundOrder $inboundOrder;
    private string $fromState;
    private string $toState;

    /**
     * 3.13 入库明细回传接口
     *
     * @param InboundOrder $inboundOrder
     * @param string $fromState
     * @param string $toState
     */
    public function __construct(InboundOrder $inboundOrder, string $fromState, string $toState)
    {
        $this->inboundOrder = $inboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $pushType = config('sf_express.common_service.sf-inbound-order-detail-push.push_type');
        $service = config('sf_express.common_service.sf-inbound-order-detail-push.service');
        $uri = config('sf_express.common_service.sf-inbound-order-detail-push.uri');
        $sfInboundOrder = $this->inboundOrder->sfInboundOrder;
        // 业务数据
        $businessData = [
            'TransactionId'      => SfTools::makeUniqueTransactionId(),
            'CompanyCode'        => $sfInboundOrder->company_code ?? 0,
            'WarehouseCode'      => $sfInboundOrder->warehouse_code ?? 0,
            'ErpOrder'           => $sfInboundOrder->erp_order ?? 0,
            'ReceiptId'          => $sfInboundOrder->receipt_id ?? 0,
            'CloseDate'          => $this->inboundOrder->put_on_at,// todo 暂定 关单时间=首次上架时间
            'ActualShipDateTime' => now()->toDateTimeString(),
            'Details'            => $this->formatOrderDetails($sfInboundOrder, $this->inboundOrder)
        ];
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
                        config('sf_express.common_service.sf-inbound-order-detail-push.body') => [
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
            'sf_company_code'     => $sfInboundOrder->company_code,
            'user_id'             => $this->inboundOrder->user_id,
            'inbound_order_id'    => $this->inboundOrder->id,
            'sf_inbound_order_id' => $sfInboundOrder->id,
            'fromState'           => $this->fromState,
            'toState'             => $this->toState,
        ], $pushType, $uri);
    }

    /**
     * 格式化订单明细
     *
     * @param SfInboundOrder $sfInboundOrder
     * @param InboundOrder $inboundOrder
     * @return array
     */
    private function formatOrderDetails(SfInboundOrder $sfInboundOrder, InboundOrder $inboundOrder): array
    {
        $detail = collect($sfInboundOrder->details['detail'] ?? [])
            ->map(fn($detail) => [
                'ErpOrderLineNum' => $detail['ErpOrderLineNum'] ?? '',
                'SkuNo'           => $detail['SkuNo'] ?? '',
                'ActualQty'       => $inboundOrder->item_count ?? 0,// 取出入库单上架的数量
                'InventoryStatus' => 10,// 状态默认 10
            ])
            ->all();

        return ['Detail' => $detail];
    }
}
