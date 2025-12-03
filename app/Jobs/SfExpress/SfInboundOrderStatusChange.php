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
use Illuminate\Support\Facades\DB;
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
    private ?int $stockTakeId;
    private ?array $batchUuidAndUsers;


    /**
     * 3.22 - 3.25 入库单状态变更回传接口
     *
     * @param  InboundOrder  $inboundOrder
     * @param  string        $fromState
     * @param  string        $toState
     * @param  string        $toSfState    //对应的顺丰状态码
     * @param  int|null      $stockTakeId  //对应本次上架品批次Id
     * @param  array|null    $batchUuidAndUsers
     */
    public function __construct(InboundOrder $inboundOrder, string $fromState, string $toState, string $toSfState, int $stockTakeId = null, array|null $batchUuidAndUsers = null)
    {
        $this->inboundOrder = $inboundOrder;
        $this->fromState = $fromState;
        $this->toState = $toState;
        $this->toSfState = $toSfState;
        $this->stockTakeId = $stockTakeId;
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
            'TransactionId' => SfTools::makeUniqueTransactionId(),//改为获取雪花算法ID
            'CompanyCode'   => $sfInboundOrder->company_code,
            'WarehouseCode' => $sfInboundOrder->warehouse_code,
            'ErpOrder'      => $sfInboundOrder->erp_order,
            'ReceiptId'     => $sfInboundOrder->receipt_id,
            'FeedbackData'  => $feedbackData
        ];

        $bodyKey = (string)config('sf_express.common_service.inbound-order-status-change.body', 'UploadPurchaseOrderStatusRequest');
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
                        $bodyKey => $businessData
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

        # 需要判断本次入库单上架的数量+历史上架数量 是否大于入库数量，如果大于则回推明细到顺丰接口需要给到「关单」时间
        if ($this->toSfState == SfInboundOrder::STATE_SF_SHELVED) {
            $putAwayCount = $this->inboundOrder->item_real_count;// 获取当前已上架数量
            if ($putAwayCount >= $this->inboundOrder->item_count) {
                // 入库单详情推送
                SfInboundOrderDetailPush::dispatch(
                    $this->inboundOrder,
                    SfInboundOrder::STATE_RESERVED,
                    SfInboundOrder::STATE_ON_SHELVES,
                    Helper::getCurrentRequestUUidAndUserAndRoleName()
                )->onQueue('sf-express:customer-inbound-order-detail-push')->afterCommit();
            }
        }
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
     * @throws Throwable
     */
    protected function getUnloadInfo(SfInboundOrder $sfInboundOrder): array
    {
        [, , $ReceivedCartonQuantity] = InboundLogic::getPutAwayData($sfInboundOrder, $this->stockTakeId);
        return [
            'InboundBatchNumber'     => $this->inboundOrder->entryId,           // 入库批次号
            'UnloadTime'             => now()->toDateTimeString(),              // 卸货时间
            'ErpOrder'               => $sfInboundOrder->erp_order,             // ERP单号
            'ReceivedCartonQuantity' => $ReceivedCartonQuantity,                // 卸货商品数量 => 本次盘点批次商品数量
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
        [$commodityMap, $stockTakeCountMap] = InboundLogic::getPutAwayData($sfInboundOrder, $this->stockTakeId);
        $entryId = $this->inboundOrder->entryId;
        $now = now()->toDateTimeString();
        $skuRemainMap = $stockTakeCountMap; // 可分配数

        // 组装产品信息
        $products = array_map(function ($item) use ($commodityMap, &$skuRemainMap) {
            $commodityId = $commodityMap[$item['sku_no']] ?? null;
            $quantity = $this->boxStrategy($skuRemainMap, $commodityId, $item);
            return [
                'Products' => [
                    'Product' => [
                        'Sku'      => $item['sku_no'],
                        'LineNo'   => $item['erp_order_line_num'],
                        'Quantity' => $quantity,
                    ],
                ],
            ];
        }, $sfInboundOrder->details_put_away);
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
            foreach ($products as &$productWrapper) {
                if (($productWrapper['Products']['Product']['Sku'] ?? null) === $sku) {
                    $currentQty = $productWrapper['Products']['Product']['Quantity'];
                    // 数量累加
                    $productWrapper['Products']['Product']['Quantity'] = $currentQty + $remain;
                    $skuRemainMap[$commodityId] = 0;
                    break; // 只分配给第一条
                }
            }
        }
        return [
            'InboundBatchNumber' => $entryId,
            'StartVerifyTime'    => $now,
            'EndVerifyTime'      => $now,
            'RejectReceiptFlag'  => false,
            'ErpOrder'           => $sfInboundOrder->erp_order,
            'Cartons'            => ['Carton' => $products]
        ];
    }

    /**
     * @param $skuRemainMap  // SKU 可分配数量(实际上架数量)
     * @param $commodityId   // 商品 ID
     * @param $item          // 顺丰箱子信息
     *
     * @return int
     * 获取 SKU 上架分配箱子策略
     * 1. 优先分配 SKU 剩余数量
     * 2. 剩余数量不够时，
     */
    protected function boxStrategy(&$skuRemainMap, $commodityId, $item): int
    {
        if ($commodityId && !empty($skuRemainMap[$commodityId])) {
            $remain = $skuRemainMap[$commodityId]; // 当前 SKU 剩余可分配上架数

            // 当前订单行需要的 sku 的数量 为（需求 - 已上架）， 如果大于 0 则分配
            # 已上架数量
            $awayQty = (int)($item['put_away_count'] ?? 0);
            $boxQty = $item['qty'] - $awayQty;// 需求 - 已上架
            $boxQty = max($boxQty, 0);// 需求数量小于 0 则为 0
            if ($boxQty <= 0) {
                return 0;// 则这个子订单没有上架数量
            }

            if ($remain >= $boxQty) { // 剩余数量足够
                $quantity = $boxQty;
                $skuRemainMap[$commodityId] -= $boxQty; // 扣除分配的数量
            } elseif ($remain > 0) { // 剩余数量不够订单行需要的数量 就直接全部给这个订单行
                $quantity = $remain;
                $skuRemainMap[$commodityId] = 0;
            } else { // 已经分完
                $quantity = 0;
            }
        } else {
            $quantity = 0;
        }

        return $quantity;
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
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    protected function getShelvedInfo(SfInboundOrder $sfInboundOrder): array
    {
        [$commodityMap, $stockTakeCountMap, , $unqualifiedCountMap] = InboundLogic::getPutAwayData($sfInboundOrder, $this->stockTakeId);
        $skuRemainMap = $stockTakeCountMap; // 可分配数
        $unqualifiedSkuRemainMap = $unqualifiedCountMap; // 不合格可分配数

        $products = DB::transaction(function () use ($sfInboundOrder, $commodityMap, &$skuRemainMap, $unqualifiedSkuRemainMap) {
            $details = $sfInboundOrder->details_put_away;
            $updates = [];
            $products = [];

            foreach ($details as $item) {
                $commodityId = $commodityMap[$item['sku_no']] ?? null;

                $quantity = $this->boxStrategy($skuRemainMap, $commodityId, $item);

                $item['put_away_count'] = ($item['put_away_count'] ?? 0) + $quantity;// 需要更新上架数量
                $updates[] = $item;

                $products[] = [
                    'LineNo'            => $item['erp_order_line_num'],
                    'Sku'               => $item['sku_no'],
                    'PutAwayTime'       => now()->toDateTimeString(),
                    'PutAwayQuantities' => [
                        'PutAwayQuantity' => [
                            'Quantity'        => $quantity,
                            'InventoryStatus' => 10,
                        ],
                    ],
                ];
            }
            // 如果有剩余未分配数量，分配到第一条匹配 SKU 的产品
            foreach ($skuRemainMap as $commodityId => $remain) {
                if ($remain <= 0) {
                    continue; // 没有剩余数量，跳过
                }
                // 找到对应 SKU
                $sku = array_search($commodityId, $commodityMap, true);
                if (empty($sku)) {
                    continue; // 未找到对应 SKU
                }
                foreach ($products as &$productWrapper) {
                    if (($productWrapper['Sku'] ?? null) === $sku) {
                        $currentQty = $productWrapper['PutAwayQuantities']['PutAwayQuantity']['Quantity'];
                        $productWrapper['PutAwayQuantities']['PutAwayQuantity']['Quantity'] = $currentQty + $remain;
                        $skuRemainMap[$commodityId] = 0;
                        break; // 只分配给第一条
                    }
                }
            }
            unset($productWrapper);

            // 不合格的
            $detailUnqualified = array_filter(array_map(function ($item) use ($commodityMap, &$unqualifiedSkuRemainMap) {
                $commodityId = $commodityMap[$item['sku_no']] ?? null;
                $quantity = InboundLogic::boxStrategy($unqualifiedSkuRemainMap, $commodityId, $item);
                return $quantity > 0 ? [
                    'LineNo'            => $item['erp_order_line_num'],
                    'Sku'               => $item['sku_no'],
                    'PutAwayTime'       => now()->toDateTimeString(),
                    'PutAwayQuantities' => [
                        'PutAwayQuantity' => [
                            'Quantity'        => $quantity,
                            'InventoryStatus' => 20,
                        ],
                    ],
                ] : null;
            }, $sfInboundOrder->details['detail']), fn($v) => !is_null($v));

            // 上架 + 不合格 合并
            $products = array_merge($products, $detailUnqualified);

            $sfInboundOrder->details_put_away = $updates;
            $sfInboundOrder->save();
            // 如果是第一次上架则更新 SF 入库单第一次上架时间
            if (!$sfInboundOrder->put_away_date) {
                $sfInboundOrder->put_away_date = now();
                $sfInboundOrder->save();
            }
            return $products;
        });

        return [
            'InboundBatchNumber' => $this->inboundOrder->entryId,
            'CompleteTime'       => Carbon::now()->toDateTimeString(),
            'ErpOrder'           => $sfInboundOrder->erp_order, // ERP单号
            'PutAways'           => ['PutAway' => $products],
        ];
    }
}
