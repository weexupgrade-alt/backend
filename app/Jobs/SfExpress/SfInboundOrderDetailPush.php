<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\InboundOrder;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic\InboundLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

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
    private ?array $batchUuidAndUsers;

    /**
     * 3.13 入库明细回传接口
     *
     * @param  InboundOrder  $inboundOrder
     * @param  string        $fromState
     * @param  string        $toState
     * @param  array|null    $batchUuidAndUsers
     */
    public function __construct(InboundOrder $inboundOrder, string $fromState, string $toState, array|null $batchUuidAndUsers = null)
    {
        $this->inboundOrder = $inboundOrder;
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

        $pushType = config('sf_express.common_service.sf-inbound-order-detail-push.push_type');
        $service = config('sf_express.common_service.sf-inbound-order-detail-push.service');
        $uri = config('sf_express.common_service.sf-inbound-order-detail-push.uri');
        $sfInboundOrder = $this->inboundOrder->sfInboundOrder;
        // 业务数据
        $businessData = [
            'TransactionId' => SfTools::makeUniqueTransactionId(),
            'CompanyCode'   => $sfInboundOrder->company_code,
            'WarehouseCode' => $sfInboundOrder->warehouse_code,
            'ErpOrder'      => $sfInboundOrder->erp_order,
            'ReceiptId'     => $sfInboundOrder->receipt_id,
            'CloseDate'     => Carbon::now()->format('Y-m-d\TH:i:sO'),// 关单时间- 商品齐了 -就关单 - 只回调一次
            'Details'       => $this->formatOrderDetails($sfInboundOrder)
        ];

        $bodyKey = (string)config('sf_express.common_service.sf-inbound-order-detail-push.body', 'UploadPurchaseOrderRequest');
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
                            'SysCode'        => SfTools::getSfSysCode(),
                            'PurchaseOrders' => [
                                'PurchaseOrder' => $businessData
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

        // 关单时间赋值
        $sfInboundOrder->close_date = now();
        $sfInboundOrder->save();
        if ($sfInboundOrder->canRunEvent('finished')) {
            $sfInboundOrder->runEvent('finished');
        }
    }

    /**
     * 格式化订单明细
     *
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    private function formatOrderDetails(SfInboundOrder $sfInboundOrder): array
    {
        [$commodityMap, $stockTakeCountMap, , $unqualifiedCountMap] = InboundLogic::getPutAwayData($sfInboundOrder);
        $skuRemainMap = $stockTakeCountMap; // 可分配数
        $unqualifiedSkuRemainMap = $unqualifiedCountMap; // 不合格可分配数
        // 组装产品信息
        $detail = array_map(function ($item) use ($commodityMap, &$skuRemainMap) {
            $commodityId = $commodityMap[$item['sku_no']] ?? null;
            $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);
            return [
                'ErpOrderLineNum' => $item['erp_order_line_num'] ?? '',
                'SkuNo'           => $item['sku_no'] ?? '',
                'ActualQty'       => $quantity,// 取出入库单上架的数量
                'InventoryStatus' => 10,// 状态默认 10
                'LotAttr1'        => Carbon::now()->format('Y-m-d'),
            ];
        }, $sfInboundOrder->details['detail']);
        // 遍历剩余可分配数,分配剩余
        foreach ($skuRemainMap as $commodityId => $remain) {
            if ($remain <= 0) {
                continue; // 没有剩余数量，跳过
            }
            // 找到对应 SKU
            $sku = array_search($commodityId, $commodityMap, true);
            if (empty($sku)) {
                continue; // 未找到对应 SKU
            }
            foreach ($detail as &$detailWrapper) {
                if (
                    $detailWrapper['ActualQty']
                ) {
                    if (($detailWrapper['SkuNo'] ?? null) === $sku) {
                        $currentQty = $detailWrapper['ActualQty'];
                        // 数量累加
                        $detailWrapper['ActualQty'] = $currentQty + $remain;
                        $skuRemainMap[$commodityId] = 0;
                        break; // 只分配给第一条
                    }
                }
            }
            unset($detailWrapper); // 释放引用
        }

        // 不合格的
        $detailUnqualified = array_filter(array_map(function ($item) use ($commodityMap, &$unqualifiedSkuRemainMap) {
            $commodityId = $commodityMap[$item['sku_no']] ?? null;
            $quantity = InboundLogic::boxStrategy($unqualifiedSkuRemainMap, $commodityId, $item);
            return $quantity > 0 ? [
                'ErpOrderLineNum' => $item['erp_order_line_num'] ?? '',
                'SkuNo'           => $item['sku_no'] ?? '',
                'ActualQty'       => $quantity,
                'InventoryStatus' => 20,
                'LotAttr1'        => Carbon::now()->format('Y-m-d'),
            ] : null;
        }, $sfInboundOrder->details['detail']), fn($v) => !is_null($v));

        // 上架 + 不合格 合并
        $detail = array_merge($detail, $detailUnqualified);

        return ['Detail' => $detail];
    }
}
