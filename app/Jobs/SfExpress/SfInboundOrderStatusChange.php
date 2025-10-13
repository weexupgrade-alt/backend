<?php

namespace App\Jobs\SfExpress;

use App\InboundOrder;
use App\InboundOrderStocktakeItem;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SfInboundOrderStatusChange implements ShouldQueue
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
    private string $toSfState;


    /**
     * 3.22 - 3.25 入库单状态变更回传接口
     *
     * @param  InboundOrder  $inboundOrder
     * @param  string        $fromState
     * @param  string        $toState
     * @param  string        $toSfState  //对应的顺丰状态码
     */
    public function __construct(InboundOrder $inboundOrder, string $fromState, string $toState, string $toSfState)
    {
        $this->inboundOrder = $inboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->toSfState = $toSfState;
    }

    /**
     * @throws Throwable
     */
    public function handle(): void
    {
        $pushType = config('sf_express.common_service.inbound-order-status-change.push_type');
        $service = config('sf_express.common_service.inbound-order-status-change.service');
        $uri = config('sf_express.common_service.inbound-order-status-change.uri');
        $sfInboundOrder = $this->inboundOrder->sfInboundOrder;

        switch ($this->toSfState) {
            case SfInboundOrder::STATE_SF_ARRIVED://到仓
                $feedbackData = $this->getArrivalInfo($sfInboundOrder);
                break;
            case SfInboundOrder::STATE_SF_UNLOAD://卸货
                $feedbackData = $this->getUnloadInfo($sfInboundOrder);
                break;
            case SfInboundOrder::STATE_SF_RECEIVED://收货
                $feedbackData = $this->getReceivedInfo($sfInboundOrder);
                break;
            case SfInboundOrder::STATE_SF_SHELVED://上架
                $feedbackData = $this->getShelvedInfo($sfInboundOrder);
                break;
            default:
                // 其他状态不处理
                return;
        }
        // 业务数据
        $businessData = [
            'SysCode'       => SfTools::getSfSysCode(),
            'Status'        => $this->toSfState,
            'TransactionId' => SfTools::makeUniqueTransactionId(),
            'CompanyCode'   => $sfInboundOrder->company_code,
            'WarehouseCode' => $sfInboundOrder->warehouse_code,
            'ErpOrder'      => $sfInboundOrder->erp_order,
            'ReceiptId'     => $sfInboundOrder->receipt_id,
            'FeedbackData'  => $feedbackData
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
                        config('sf_express.common_service.inbound-order-status-change.body') => $businessData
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
            'outbound_order_id'   => $this->inboundOrder->id,
            'sf_inbound_order_id' => $sfInboundOrder->id,
            'fromState'           => $this->fromState,
            'toState'             => $this->toState,
            'toSfState'           => $this->toSfState,
        ], $pushType, $uri);
    }

    /**
     * @desc 获取到仓信息
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     */
    protected function getArrivalInfo(SfInboundOrder $sfInboundOrder): array
    {
        return [
            'InboundBatchNumber' => $this->inboundOrder->entryId,   // 入库批次号
            'ArrivalTime'        => now()->toDateTimeString(),      // 入库时间
            'ErpOrder'           => $sfInboundOrder->erp_order,     // ERP单号
        ];
    }

    /**
     * @desc 获取卸货信息
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     */
    protected function getUnloadInfo(SfInboundOrder $sfInboundOrder): array
    {
        return [
            'InboundBatchNumber'     => $this->inboundOrder->entryId,           // 入库批次号
            'UnloadTime'             => now()->toDateTimeString(),              // 卸货时间
            'ErpOrder'               => $sfInboundOrder->erp_order,             // ERP单号
            'ReceivedCartonQuantity' => $this->inboundOrder->item_real_count,   // 卸货商品数量 => 对应至美通的实收件数
        ];
    }

    /**
     * @desc 获取收货信息
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    protected function getReceivedInfo(SfInboundOrder $sfInboundOrder): array
    {
        [$commodityMap, $stockTakeCountMap] = $this->getPutAwayData($sfInboundOrder);
        $entryId = $this->inboundOrder->entryId;
        $now = now()->toDateTimeString();
        // 组装产品信息
        $products = array_map(function ($item) use ($commodityMap, $stockTakeCountMap) {
            $commodityId = $commodityMap[$item['sku_no']] ?? null;
            $quantity = $commodityId ? ($stockTakeCountMap[$commodityId] ?? 0) : 0;

            return [
                'Carton' => [
                    'Products' => [
                        'Product' => [
                            'Sku'      => $item['sku_no'],
                            'LineNo'   => $item['erp_order_line_num'],
                            'Quantity' => $quantity,
                        ],
                    ],
                ]
            ];
        }, $sfInboundOrder->details['detail']);

        return [
            'InboundBatchNumber' => $entryId,
            'StartVerifyTime'    => $now,
            'EndVerifyTime'      => $now,
            'RejectReceiptFlag'  => false,
            'ErpOrder'           => $sfInboundOrder->erp_order,
            'Cartons'            => $products
        ];
    }

    /**
     * @desc 根据入库单详情的 sku_no 获取对应上架数据
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    protected function getPutAwayData(SfInboundOrder $sfInboundOrder): array
    {
        // 获取 sf sku_no => 至美通commodity_id 的映射
        $commodityMap = $sfInboundOrder->getInboundOrderProductIds();
        // 获取盘点记录
        $stockTakeIds = $this->inboundOrder->stockTake->pluck('id')->all();
        $stockTakeItems = InboundOrderStocktakeItem::query()
            ->whereIn('stocktake_id', $stockTakeIds)
            ->where('warehouse_id', $this->inboundOrder->warehouse_id)
            ->get(['commodity_id', 'put_item_count']);

        // commodity_id => put_item_count 汇总
        $stockTakeCountMap = $stockTakeItems
            ->groupBy('commodity_id')
            ->map(fn($items) => $items->sum('put_item_count'))
            ->toArray();

        return [$commodityMap, $stockTakeCountMap];
    }

    /**
     * @desc 获取上架信息
     *
     * 示例:
     * <InboundBatchNumber>25040720250408</InboundBatchNumber>
     * <CompleteTime>2025-04-08 09:08:42</CompleteTime>// 上架时间
     * <CompleteBatch>true</CompleteBatch>// 入库单是否所有商品都上架
     * <ErpOrder>MKT-陈列道具-20250407</ErpOrder>// ERP单号
     * <PutAways>
     *   <PutAway>
     *     <Sku>POPMART202500000002</Sku>
     *     <PutAwayTime>2025-04-08 09:11:19</PutAwayTime>
     *     <PutAwayQuantities>
     *       <PutAwayQuantity>
     *         <Quantity>11</Quantity>
     *         <InventoryStatus>10</InventoryStatus>
     *       </PutAwayQuantity>
     *     </PutAwayQuantities>
     *   </PutAway>
     * </PutAways>
     *
     * @param $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    protected function getShelvedInfo($sfInboundOrder): array
    {
        [$commodityMap, $stockTakeCountMap] = $this->getPutAwayData($sfInboundOrder);
        // 组装产品信息
        $products = array_map(function ($item) use ($commodityMap, $stockTakeCountMap) {
            $commodityId = $commodityMap[$item['sku_no']] ?? null;
            $quantity = $commodityId ? ($stockTakeCountMap[$commodityId] ?? 0) : 0;
            return [
                'PutAway' => [
                    'LineNo'            => $item['erp_order_line_num'],
                    'Sku'               => $item['sku_no'],
                    'PutAwayTime'       => Carbon::now()->toDateTimeString(),
                    'PutAwayQuantities' => [
                        'PutAwayQuantity' => [
                            'Quantity'        => $quantity,
                            'InventoryStatus' => 10,
                        ],
                    ],
                ]
            ];
        }, $sfInboundOrder->details['detail']);

        return [
            'InboundBatchNumber' => $this->inboundOrder->entryId,
            'CompleteTime'       => Carbon::now()->toDateTimeString(),
            'ErpOrder'           => $sfInboundOrder->erp_order,// ERP单号
            'PutAways'           => [$products],
        ];
    }
}
