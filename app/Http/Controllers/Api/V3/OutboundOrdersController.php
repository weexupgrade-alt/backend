<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\Services\OutboundOrdersService;
use App\Http\Requests\Api\V3\GetTrackStatusRequest;
use App\Http\Requests\Api\V3\OutboundBatchConfirmRequest;
use App\Http\Requests\Api\V3\OutboundOrderIndexRequest;
use App\Http\Requests\Api\V3\OutboundOrderRequest;
use App\Http\Requests\Api\V3\OutboundOrderTransferRequest;
use App\Http\Requests\Api\V3\OutboundOrderUpdateRequest;
use App\InboundOrder;
use App\Models\OutboundOrderLogistics;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\ShippingOrder;
use App\Warehouse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class OutboundOrdersController extends ApiController
{
    protected OutboundOrdersService $outboundOrdersService;

    public function __construct()
    {
        $this->outboundOrdersService = new OutboundOrdersService();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param OutboundOrderIndexRequest $request
     * @return JsonResponse
     * @throws ValidationException
     * @throws Exception
     * 查询出库单列表
     */
    public function index(OutboundOrderIndexRequest $request): JsonResponse
    {
        $start = microtime(true);

        $request->validate(
            array_merge(
                GeneralParameterValidationParams::validateErpName(),
                GeneralParameterValidationParams::validateLimit()
            ),
            array_merge(
                GeneralParameterValidationParams::validateErpNameMessage(),
                GeneralParameterValidationParams::validateLimitMessage()
            )
        );

        $data = $this->outboundOrdersService->index($request);

        $duration = round((microtime(true) - $start) * 1000, 2);

        $responseJson = json_encode($data);
        $responseSize = strlen($responseJson);
        // @codingStandardsIgnoreLine
        Helper::writeLog('debug', '[出库单接口] 请求结束' . json_encode([
            'duration_ms' => $duration,
            'response_size_bytes' => $responseSize,
        ]));

        return $this->response($data);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $orderId
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException|ApiV3Exception
     * 查询出库单详情
     */
    public function show($orderId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $data = $this->outboundOrdersService->show($orderId, null, $request->input('erpName'));
        return $this->response($data);
    }

    /**
     * @param $erpOrderId
     * @param Request $request
     * @return JsonResponse
     * @throws ApiV3Exception
     * ERP查询出库单详情
     */
    public function erpShow($erpOrderId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        // 只支持店小秘的订单查询
        $data = $this->outboundOrdersService->show(null, $erpOrderId, $request->input('erpName'));
        return $this->response($data);
    }


    /**
     * User: Yan
     * @param OutboundOrderRequest $request
     * @return JsonResponse
     * @throws LogicException|ApiV3Exception
     * 创建出库单
     */
    public function store(OutboundOrderRequest $request): JsonResponse
    {
        $requestData = $request->validated();
        switch ($request->input('orderType')) {
            # 一件代发单
            case ShippingOrder::TYPE_OUTBOUND_ORDER:
                $orderType = ShippingOrder::TYPE_OUTBOUND_ORDER;
                $requestData['items'] = $this->mergeBoxItems($requestData['items']);
                $res = $this->outboundOrdersService->store($requestData, $orderType);
                break;
            # 三方 面单上传
            case ShippingOrder::TYPE_CUSTOMER_LABEL:
                $orderType = ShippingOrder::TYPE_CUSTOMER_LABEL;
                //字段格式转换
                $requestArr['reference_1'] = $requestData['reference1'] ?? '';
                $requestArr['packing_slip_base64'] = $requestData['packingSlipFileBase64'] ?? null;// 箱唛
                $requestArr['packing_list_base64'] = $requestData['packingListFileBase64'] ?? null;// 装箱单
                $requestArr['invoice_base64'] = $requestData['invoiceFileBase64'] ?? null;// 发票
                $requestArr['other_base64'] = $requestData['otherFileBase64'] ?? null;// 其他
                $requestArr['box'] = [
                    'items'              => $this->mergeBoxItems($requestData['items']),
                    'label_image_base64' => $requestData['labelImageFileBase64'],
                    'tracking_no'        => $requestData['trackingNumber'],
                    'package_type'       => $requestData['packageType'] ?? null,
                ];
                $requestArr['warehouseId'] = $requestData['warehouseId'];
                $requestArr['erp_name'] = $requestData['erpName'] ?? '';
                $requestArr['erp_order_id'] = $requestData['erpOrderId'] ?? '';
                $res = $this->outboundOrdersService->store($requestArr, $orderType);
                break;
            # 三方 面单直连
            case ShippingOrder::TYPE_BILL_TO_THIRD:
                $orderType = ShippingOrder::TYPE_BILL_TO_THIRD;
                $requestData['box'] = [
                    'items'        => $this->mergeBoxItems($requestData['items']),
                    'package_type' => $requestData['packageType'] ?? null,
                ];
                $requestData['billThirdParty'] = [
                    'bill_third_party_account'     =>
                        $requestData['formData']['billThirdParty']['billThirdPartyAccount'] ?? '',
                    'bill_third_party_postal_code' =>
                        $requestData['formData']['billThirdParty']['billThirdPartyPostalCode'] ?? '',
                ];
                $requestData['formData'] = [
                    'billThirdParty' => $requestData['billThirdParty'],
                    'package_type'   => $requestData['packageType'] ?? null,
                    'reference_1'    => $requestData['formData']['reference1'] ?? '',
                    'reference_2'    => $requestData['formData']['reference2'] ?? '',
                    'shipping_channel_key' => $requestData['formData']['shippingChannelKey'] ?? '',
                    'warehouseId'          => $requestData['warehouseId'],
                    'ship_from'      => [
                        'bill_third_party_account'     => Arr::get(
                            $requestData,
                            'formData.billThirdParty.billThirdPartyAccount',
                            ''
                        ),
                        'bill_third_party_postal_code' => Arr::get(
                            $requestData,
                            'formData.billThirdParty.billThirdPartyPostalCode',
                            ''
                        ),
                    ],
                    'ship_to'        => [
                        'city'                 => $requestData['formData']['shipTo']['city'] ?? '',
                        'contact_name'         => $requestData['formData']['shipTo']['contactName'] ?? '',
                        'country'              => $requestData['formData']['shipTo']['country'] ?? '',
                        'email'                => $requestData['formData']['shipTo']['email'] ?? '',
                        'phone'                => $requestData['formData']['shipTo']['phone'] ?? '',
                        'postal_code'          => $requestData['formData']['shipTo']['postalCode'] ?? '',
                        'state'                => $requestData['formData']['shipTo']['state'] ?? '',
                        'street1'              => $requestData['formData']['shipTo']['street1'] ?? '',
                        'street2'              => $requestData['formData']['shipTo']['street2'] ?? '',
                    ],
                ];
                $requestData['packing_slip_base64'] = $requestData['packingSlipFileBase64'] ?? null;
                $requestData['packing_list_base64'] = $requestData['packingListFileBase64'] ?? null;// 装箱单
                $requestData['invoice_base64'] = $requestData['invoiceFileBase64'] ?? null;// 发票
                $requestData['other_base64'] = $requestData['otherFileBase64'] ?? null;// 其他
                $requestData['erp_name'] = $requestData['erpName'] ?? '';
                $requestData['erp_order_id'] = $requestData['erpOrderId'] ?? '';
                $res = $this->outboundOrdersService->store($requestData, $orderType);
                break;
            default:
                throw new ApiV3Exception(Helper::trans('v3.outbound-orders.store.unsupported-order-type'));
        }
        return $this->response($res);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @return array
     * 合并箱子重复商品，叠加数量
     */
    public function mergeBoxItems(array $boxArr): array
    {
        $items = [];
        foreach ($boxArr as $item) {
            if (isset($items[$item['commodityId']])) {
                $items[$item['commodityId']]['count'] += $item['count'];
                $items[$item['commodityId']]['id'] = $item['commodityId'];
            } else {
                $item['id'] = $item['commodityId'];
                $items[$item['commodityId']] = $item;
            }
        }
        return array_values($items);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $orderId
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException|ApiV3Exception 作废订单
     */
    public function destroy($orderId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $this->outboundOrdersService->cancel([$orderId]);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $trackingNo
     * @param OutboundOrderUpdateRequest $request
     * @return JsonResponse
     * 根据 tracking_no 更新出库单的信息
     * @throws ApiV3Exception
     * @throws LogicException
     */
    public function updateTracking($trackingNo, OutboundOrderUpdateRequest $request): JsonResponse
    {
        $this->outboundOrdersService->updateTracking($trackingNo, $request->all());
        return $this->response();
    }


    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param GetTrackStatusRequest $request
     * @return JsonResponse
     * @throws ApiV3Exception 获取物流信息
     */
    public function getTrackStatus(GetTrackStatusRequest $request): JsonResponse
    {
        $multiTrackingNumbers = $request->input('multiTrackingNumbers');
        if (isset($multiTrackingNumbers)) {
            $multiTrackingNumbers = explode(',', $multiTrackingNumbers);
            if (count($multiTrackingNumbers) > 50) {
                throw new ApiV3Exception(Helper::trans('v3.outbound-orders.get-track-status.exceed-tracking-number-limit'));
            }
        }
        $order = OutboundOrder::query();

        if ($multiTrackingNumbers) {
            if (count($multiTrackingNumbers) > 1) {
                $order->where(function ($_query) use ($multiTrackingNumbers) {
                    $_query->orWhereIn('tracking_no', $multiTrackingNumbers);
                });
            } else {
                $multiTrackingNumbers = array_pop($multiTrackingNumbers);
                $order->where(function ($_query) use ($multiTrackingNumbers) {
                    $_query->orWhere('tracking_no', $multiTrackingNumbers);
                });
            }
        }
        $order = $order->get();
        $data = [];
        foreach ($order as $item) {
            // 根据订单 id 获取订单的完整物流轨迹信息
            $result = OutboundOrderLogistics::getFullOrderLogisticsByOrderId($item->id);
            if (isset($result[0]['event_cn_description']) && isset($result[0]['event_time'])) {
                $arr['delivery_description'] = $result[0]['event_time'];
                $arr['delivery_status'] = $result[0]['event_cn_description'];
                $data[] = $arr;
            }
        }
        if (!$data) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.get-track-status.channel-unavailable'));
        }
        return $this->response($data);
    }

    /**
     * @param OutboundBatchConfirmRequest $request
     * @return JsonResponse
     * User: Yan
     * DateTime: 2024/12/9
     * 批量出库单确认
     * 最低 1 个 出库单， 最多 50 个出库单
     * 单独走一个队列 backend_task_v3_api,backend_task_osm_v3_api
     * @throws ApiV3Exception
     * @throws Exception
     */
    public function batchConfirm(OutboundBatchConfirmRequest $request): JsonResponse
    {
        $serviceClass = BTaskOutboundOrdersConfirm::class;
        try {
            $specificIds = $request->input('specificIds', []);
            $request->merge(['currentState' => ShippingOrder::STATE_DRAFT]);
            return $this->response(
                $this->outboundOrdersService->subBatchConfirm($request, $serviceClass, $specificIds)
            );
        } catch (\Throwable $throwable) {
            $message = $throwable->getMessage();
            throw new ApiV3Exception($message);
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @return JsonResponse
     * 批量确认任务结果查询
     * @throws ApiV3Exception
     */
    public function batchConfirmTask(string $taskId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        try {
            return $this->response(
                $this->outboundOrdersService->getBatchConfirmTask($taskId)
            );
        } catch (\Throwable $throwable) {
            $message = $throwable->getMessage();
            throw new ApiV3Exception($message);
        }
    }

    /**
     * 获取-亚马逊地址信息（用于批量中转）
     * @return JsonResponse
     */
    public function amazonWarehouses(): JsonResponse
    {
        $configList = Cache::remember('amazon_warehouses_config', 216000, function () {
            return config('amazon_warehouses');
        });
        return $this->response($configList);
    }

    /**
     * @param OutboundOrderTransferRequest $request
     * @return JsonResponse
     * 创建出库单 - 批量中转
     * @throws ApiV3Exception
     * @throws LogicException
     */
    public function storeTransfer(OutboundOrderTransferRequest $request): JsonResponse
    {
        $requestData = $request->validated();

        $commodityItems = [];
        $boxes = [];
        $data['commodities'] = [];
        $data['boxes'] = [];
        // 处理非转运 产品集合字段
        if (!empty($requestData['commodityItems'])) {
            $commodityIds = array_column($requestData['commodityItems'], 'commodityId');
            $commodities = Commodity::query()
                ->whereIn('id', $commodityIds)
                ->where('user_id', Auth::id())
                ->pluck('id')->toArray();
            foreach ($requestData['commodityItems'] as $item) {
                if (!in_array($item['commodityId'], $commodities)) {
                    // 如果商品不存在，抛出异常
                    throw new ApiV3Exception(
                        Helper::trans(
                            'outbound-order-transfer.product-not-exist',
                            ['commodityId' => $item['commodityId']]
                        )
                    );
                }
                $transformedBarcodes = [];
                if (!empty($item['newBarcodes'])) {
                    foreach ($item['newBarcodes'] as $barcode) {
                        $transformedBarcodes[] = [
                            'new_barcode' => $barcode['newBarcode'],// 转换字段名
                            'count' => $barcode['count'],
                        ];
                    }
                }

                $commodityItems[] = [
                    'id' => $item['commodityId'],// 字段名转换
                    'count' => $item['count'],
                    'newBarcodes' => $transformedBarcodes,
                ];
            }
            $data['commodities'] = $commodityItems;
        }
        // 处理转运 箱子合集
        if (!empty($requestData['boxItems'])) {
            // 先按 entryId 分组，避免重复查询
            $grouped = collect($requestData['boxItems'])->groupBy('entryId');

            foreach ($grouped as $entryId => $boxItems) {
                // 一次性查出所有 box 和商品
                /** @phpstan-ignore-next-line */
                $inbound = InboundOrder::query()
                    ->whereHas('boxes', function ($q) {
                        $q->whereDoesntHave('order');// 确保箱子没有关联到其他出库单
                    })
                    ->where('entryId', $entryId)// 头程号
                    ->where('user_id', Auth::id())// 当前用户的入库单
                    ->where('is_transport', true)// 转运入库单
                    ->where('state', InboundOrder::STATE_ON_SHELVES)// 上架状态
                    ->where('warehouse_id', $requestData['warehouseId'])// 入库单必须处于指定仓库
                    ->with(['boxes.items.commodity'])
                    ->first();
                if (!$inbound) {
                    // 对应的入库单不存在
                    throw new ApiV3Exception(
                        Helper::trans(
                            'outbound-order-transfer.invalid',
                            ['entryId' => $entryId]
                        )
                    );
                }
                // 至少有一个箱子,没有关联到其他出库单
                if (!isset($inbound->boxes) || !count($inbound->boxes) > 0) {
                    throw new ApiV3Exception(
                        // 该入库单 :entryId 已没有可用箱子
                        Helper::trans('outbound-order-transfer.boxes-no', ['entryId' => $entryId])
                    );
                }
                foreach ($boxItems as $item) {
                    $boxInfo = $inbound->boxes->firstWhere('id', $item['boxId']);
                    if (!$boxInfo) {
                        // 对应的箱子不存在
                        throw new ApiV3Exception(Helper::trans(
                            'warehouse-entries.preprocess-inbound-box.request-box-not-exists',
                            ['boxId' => $item['boxId']]
                        ));
                    }
                    $boxes[] = [
                        'box_id' => (string)$boxInfo->id,
                        'boxIndex' => (string)($boxInfo->boxId ?? ''), // 若你希望是序号索引，可调整为 $loopIndex+1
                        'entryId' => $entryId,
                        'items' => $boxInfo->items->map(function ($boxItem) {
                            return [
                                'SKU' => $boxItem->commodity->SKU,
                                'barCode' => $boxItem->commodity->barCode,
                                'commodity_id' => (string)$boxItem->commodity_id,
                                'count' => $boxItem->count,
                                'id' => (string)$boxItem->id,
                            ];
                        })->values()->toArray(),
                    ];
                }
            }
            $data['boxes'] = $boxes;
        }
        // 处理发货信息字段
        $data['formData']['consigneeAddress'] = [
            'country' => $requestData['formData']['country'],
            'company_name' => $requestData['formData']['warehouseName'] ?? null,
            'street1' => $requestData['formData']['street1'] ?? null,
            'street2' => $requestData['formData']['street2'] ?? null,
            'state' => $requestData['formData']['state'] ?? null,
            'postal_code' => $requestData['formData']['postalCode'] ?? null,
            'city' => $requestData['formData']['city'] ?? null,
        ];
        $data['formData']['sub_box_type'] = $requestData['formData']['subBoxType'] ?? false; // 默认值为 false
        $data['formData']['warehouse_code'] = $requestData['formData']['warehouseCode'] ?? null; // 默认值为 null
        $data['formData']['third_part_order_id'] = $requestData['formData']['thirdPartOrderId'] ?? null;
        $data['formData']['reference_1'] = $requestData['formData']['reference'] ?? null;
        $data['warehouseId'] = $requestData['warehouseId'];
        $data['isTransport'] = $requestData['isTransport'];
        $data['packing_list_base64'] = $requestData['packingListFileBase64'] ?? null;
        $data['invoice_base64'] = $requestData['invoiceFileBase64'] ?? null;
        $data['other_base64'] = $requestData['otherFileBase64'] ?? null;
        $data['erp_name'] = $requestData['erpName'];
        $data['erp_order_id'] = $requestData['erpOrderId'];
        $response = $this->outboundOrdersService->store($data, OutboundOrder::TYPE_TRANSFER);
        return $this->response($response);
    }
}
