<?php

namespace App\Http\Controllers\Api\Temu;

use App\Http\Requests\Temu\OrdersController\OrderCreateRequest;
use App\Http\Requests\Temu\OrdersController\OrderInfoRequest;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBatchOrderService;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrdersController extends TemuController
{
    // TODO: 和系统内的进行对应
    // 接单状态枚举
    public const ORDER_STATUS = [
        10 => '接单成功',
        20 => '组波成功',
        30 => '拣货完成',
        40 => '打包完成',
        50 => '发货完成',
        55 => '订单取消接单成功（异步）',
        60 => '订单取消成功',
        70 => '订单取消失败',
        99 => '订单异常（带原因）'
    ];

    /**
     * @desc   4.1 下单接口 不带面单
     * bg.certified.warehouse.order.create
     * @param OrderCreateRequest $request
     * @return array
     */
    public function orderCreate(OrderCreateRequest $request)
    {
        $preData = $request->all();
        $preData['user_id'] = auth()->id();

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $batchOrder = TemuQueryBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($batchOrder) {
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $batchOrder->batch_order_no,
                    'orderStatus' => $batchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
        }
        // 检查相同订单号是不是已经被取消过
        $canceledBatchOrder = TemuQueryBatchOrder::onlyTrashed()->where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($canceledBatchOrder) {
            return [
                'success' => false,
                'errorCode' => self::ORDER_ALREADY_CANCELED['code'],
                'errorMsg' => self::ORDER_ALREADY_CANCELED['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
        // 检查仓库是否支持
        if (!TemuTools::checkSupportWarehouseCode($preData['cwWarehouseCode'])) {
            return [
                'success' => false,
                'errorCode' => self::UN_SUPPORT_WAREHOUSES['code'],
                'errorMsg' => self::UN_SUPPORT_WAREHOUSES['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
        // 检查物流渠道是否支持
        if (!TemuTools::checkSupportLogisticsProduct($preData['cwWarehouseCode'], $preData['logisticsProductList'][0])) {
            return [
                'success' => false,
                'errorCode' => self::UN_SUPPORT_SHIPPING_CHANNEL['code'],
                'errorMsg' => self::UN_SUPPORT_SHIPPING_CHANNEL['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
        // 业务逻辑
        try {
            DB::beginTransaction();
            $orderList = collect($preData['orderList'])->groupBy('orderSn')->toArray();
            // 拆单
            $preData['splitOrderList'] = $this->splitLogic($orderList);

            /** @var TemuQueryBatchOrderService $service */
            $service = TemuService::getService(TemuQueryBatchOrder::class);
            $batchOrder = $service::store($preData);
            $batchOrder->runEvent('accept');
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'batchOrderNo' => $batchOrder->batch_order_no,
                    'orderStatus' => $batchOrder->status
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = join(',', $e->validator->errors()->all());
            }
            // 飞书通知
            TemuNotify::responseError(self::ORDER_CREATE_ERROR['msg'] . ':' . $message, $e);
            return [
                'success' => false,
                'errorCode' => self::ORDER_CREATE_ERROR['code'],
                'errorMsg' => self::ORDER_CREATE_ERROR['msg'] . ':' . $message,
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 4.6 合作仓订单信息查询
     * bg.certified.warehouse.order.info.get
     * 包含小包单和大宗单
     * @param OrderInfoRequest $request
     * @return array
     */
    public function orderInfo(OrderInfoRequest $request)
    {
        $batchOrderNo = $request->json('batchOrderNo'); // 批次单号
        // 业务逻辑
        try {
            $temuQueryBatchOrder = TemuQueryBatchOrder::withTrashed()->where('batch_order_no', $batchOrderNo)->first();
            if ($temuQueryBatchOrder) {
                $orderList = TemuQueryBatchOrderList::withTrashed()->where('batch_id', $temuQueryBatchOrder->id)->first();
                $res = [
                'success' => true,
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $temuQueryBatchOrder->batch_order_no,
                    'warehouseCode' => $temuQueryBatchOrder->cw_warehouse_code,
                    'logisticsProductCode' => data_get($temuQueryBatchOrder->logistics_product_list, '0', ''),
                    'orderStatus' => $temuQueryBatchOrder->status,
                ],
                'serverTime' => time()
                ];
                if ($temuQueryBatchOrder->state == TemuQueryBatchOrder::STATE_SHIPPED) {
                    // 包裹详情，订单发运后即状态为 50 必填，平台面单可不填
                    $outboundOrder = $orderList->outboundOrder;
                    $res['result']['packageList'] = [
                        [
                            'carrierName' => data_get(config('temu.carrier_map'), $outboundOrder->shipping_channel_key, ''),
                            'trackingNumber' => $outboundOrder->tracking_no,
                            'deliveryTime' => $orderList->updated_at->timestamp,
                            'orderList' => [
                                [
                                'orderSn' => TemuTools::getSplitOrderListWithKey($orderList->split_order_list, 'orderSn'),
                                'cwSkuCode' => TemuTools::getSplitOrderListWithKey($orderList->split_order_list, 'cwSkuCode'),
                                'qty' => (int)TemuTools::getSplitOrderListWithKey($orderList->split_order_list, 'qty'),
                                ]
                            ],
                        ]
                    ];
                }
                if ($temuQueryBatchOrder->state == TemuQueryBatchOrder::STATE_CANCELLED) {
                    $res['result']['failReason'] = $orderList->delete_reason;
                }
                return $res;
            }
            $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::withTrashed()->where('batch_order_no', $batchOrderNo)->first();
            if ($temuQueryBulkBatchOrder) {
                $res = [
                'success' => true,
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $temuQueryBulkBatchOrder->batch_order_no,
                    'warehouseCode' => $temuQueryBulkBatchOrder->cw_warehouse_code,
                    'logisticsProductCode' => data_get($temuQueryBulkBatchOrder->logistics_product_list, '0', ''),
                    'orderStatus' => $temuQueryBulkBatchOrder->status,
                ],
                'serverTime' => time()
                ];
                if ($temuQueryBulkBatchOrder->state == TemuQueryBatchOrder::STATE_CANCELLED) {
                    $orderList = TemuQueryBulkBatchOrderList::withTrashed()->where('bulk_batch_id', $temuQueryBulkBatchOrder->id)->first();
                    $res['result']['failReason'] = $orderList->delete_reason;
                }
                return $res;
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();
            // 飞书通知
            TemuNotify::responseError(self::ORDER_INFO_GET_FAILED['msg'] . ':' . $message, $e);
            return [
                'success' => false,
                'errorCode' => self::ORDER_INFO_GET_FAILED['code'],
                'errorMsg' => self::ORDER_INFO_GET_FAILED['msg'] . ':' . $message,
                'result' => [
                    'batchOrderNo' => $batchOrderNo,
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }

        // 未查询到订单
        return [
            'success' => false,
            'errorCode' => self::ORDER_NOT_FOUND['code'],
            'errorMsg' => self::ORDER_NOT_FOUND['msg'],
            'result' => [
                'batchOrderNo' => $batchOrderNo,
                'orderStatus' => 99
            ],
            'serverTime' => time()
        ];
    }
}
