<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\Services\OutboundOrdersService;
use App\Http\Requests\Api\V3\GetTrackStatusRequest;
use App\Http\Requests\Api\V3\OutboundBatchConfirmRequest;
use App\Http\Requests\Api\V3\OutboundOrderIndexRequest;
use App\Http\Requests\Api\V3\OutboundOrderRequest;
use App\Http\Requests\Api\V3\OutboundOrderUpdateRequest;
use App\Models\OutboundOrderLogistics;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\ShippingOrder;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
}
