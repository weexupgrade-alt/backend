<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\Services\OutboundOrdersService;
use App\Http\Requests\Api\V3\GetTrackStatusRequest;
use App\Http\Requests\Api\V3\OutboundOrderIndexRequest;
use App\Http\Requests\Api\V3\OutboundOrderRequest;
use App\OutboundOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Logistics\LogisticsService;
use App\ShippingOrder;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::$validateErpNameMessage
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
            GeneralParameterValidationParams::$validateErpNameMessage
        );
        $data = $this->outboundOrdersService->show($orderId);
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
            GeneralParameterValidationParams::$validateErpNameMessage
        );
        // 只支持店小秘的订单查询
        $data = $this->outboundOrdersService->show(null, $erpOrderId);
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
                $this->outboundOrdersService->store($requestData, $orderType);
                break;
            # 三方 面单上传
            case ShippingOrder::TYPE_CUSTOMER_LABEL:
                $orderType = ShippingOrder::TYPE_CUSTOMER_LABEL;
                //字段格式转换
                foreach ($requestData['boxes'] as &$box) {
                    $box['label_image_base64'] = $box['labelImageFileBase64'];
                    $box['tracking_no'] = $box['trackingNumber'];
                    $box['package_type'] = $box['packageType'];
                    $box['items'] = $this->mergeBoxItems($box['items']);
                }
                $requestData['deliveries']['reference_1'] = $requestData['deliveries']['reference1'] ?? '';
                unset($requestData['deliveries']['reference1']);
                $this->outboundOrdersService->store($requestData, $orderType);
                break;
            # 三方 面单直连
            case ShippingOrder::TYPE_BILL_TO_THIRD:
                $orderType = ShippingOrder::TYPE_BILL_TO_THIRD;
                // 字段格式转换
                foreach ($requestData['deliveries'] as &$deliveriesInfo) {
                    // box 里面需要包材
                    foreach ($deliveriesInfo['boxes'] as &$box) {
                        $box['package_type'] = $box['packageType'];
                        $box['items'] = $this->mergeBoxItems($box['items']);
                    }
                    //formData处理
                    $deliveriesInfo['formData']['reference_1'] = $deliveriesInfo['formData']['reference1'] ?? '';
                    $deliveriesInfo['formData']['reference_2'] = $deliveriesInfo['formData']['reference2'] ?? '';
                    $deliveriesInfo['formData']['shipping_channel_key'] =
                        $deliveriesInfo['formData']['shippingChannelKey'] ?? '';
                    $deliveriesInfo['formData']['ship_to'] = $deliveriesInfo['formData']['shipTo'];
                    $deliveriesInfo['formData']['ship_from'] = $deliveriesInfo['formData']['shipFrom'];
                    $deliveriesInfo['formData']['ship_from']['contact_name'] =
                        $deliveriesInfo['formData']['ship_from']['contactName'] ?? '';
                    $deliveriesInfo['formData']['ship_to']['contact_name'] =
                        $deliveriesInfo['formData']['ship_to']['contactName'];
                    $deliveriesInfo['formData']['ship_to']['postal_code'] =
                        $deliveriesInfo['formData']['ship_to']['postalCode'];
                    $deliveriesInfo['formData']['billThirdParty']['bill_third_party_account'] =
                        $deliveriesInfo['formData']['billThirdParty']['billThirdPartyAccount'] ?? '';
                    $deliveriesInfo['formData']['billThirdParty']['bill_third_party_postal_code'] =
                        $deliveriesInfo['formData']['billThirdParty']['billThirdPartyPostalCode'] ?? '';
                }
                $this->outboundOrdersService->store($requestData, $orderType);
                break;
            default:
                throw new ApiV3Exception('不支持的出库单类型');
        }
        return $this->response();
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
            GeneralParameterValidationParams::$validateErpNameMessage
        );
        $this->outboundOrdersService->cancel([$orderId]);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $trackingNo
     * @param Request $request
     * @return JsonResponse
     * 更新Tracking
     * @throws LogicException
     * @throws ValidationException|ApiV3Exception
     */
    public function updateTracking($trackingNo, Request $request): JsonResponse
    {
        \App\Helper::deprecatedLog('v3.updateTracking');
        // 验证下箱子里面的tracking_no参数是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::$validateErpNameMessage
        );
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
        $shippingChannelKey = $request->json('shippingChannelKey');
        $multiTrackingNumbers = $request->json('multiTrackingNumbers');
        if (isset($multiTrackingNumbers)) {
            $multiTrackingNumbers = explode(',', $multiTrackingNumbers);
            if (count($multiTrackingNumbers) > 50) {
                throw new ApiV3Exception('运单号不能超过50个');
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
        $dhlChannelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX'];
        $osmChannelKeys = ['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        $data = [];
        foreach ($order as $item) {
            if (in_array($shippingChannelKey, array_merge($dhlChannelKeys, $osmChannelKeys))) {
                $channelKeys = $this->getChannelKeys();
                $company = $channelKeys[$shippingChannelKey];
                $result = LogisticsService::getTrackingStatusV2($company, $item->warehouse_id, $item->tracking_no);
                if (isset($result[0]['event_cn_description']) && isset($result[0]['event_time'])) {
                    $arr['delivery_description'] = $result[0]['event_time'];
                    $arr['delivery_status'] = $result[0]['event_cn_description'];
                    $data[] = $arr;
                }
            }
        }
        if (!$data) {
            throw new ApiV3Exception('渠道不可用 请选择其他渠道');
        }
        return $this->response($data);
    }
    private array $config_files = [
        'us_dhl',
        'us_fedex',
        'us_osm',
        'us_ups',
        'us_exp',
        'us_asendia',
    ];
    private function getChannelKeys(): array
    {
        $channel_keys = [];
        foreach ($this->config_files as $config) {
            $config_file = "channel_" . $config;
            $shipping_config = config("shipping." . $config_file);
            foreach ($shipping_config as $channel_key => $channel) {
                if (isset($channel['disabled']) && $channel['disabled']) {
                    continue; // 被禁用的渠道不查询
                }
                //如果配置为void则跳出
                if ($channel['api'] == 'void') {
                    continue;
                }
                $apiClass = config('shipping.api.' . $channel['api'])['class'];
                $channel_keys[$channel_key] = $apiClass::CHANNEL_NAME;
            }
        }
        return $channel_keys;
    }
}
