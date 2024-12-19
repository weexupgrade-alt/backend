<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Http\Requests\Api\V3\OutboundOrderRequest;
use App\OutboundOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\InterfaceV3\OutboundOrdersService;
use App\Services\Logistics\LogisticsService;
use App\ShippingOrder;
use App\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException|LogicException
     * @throws Exception
     * 查询出库单列表
     */
    public function index(Request $request): JsonResponse
    {
        //queryMultiOrderId  订单号/跟踪号
        //SKU  SKU/条码
        //queryContactName  收件人
        //warehouseId 仓库id
        //queryRefNo  参考号
        //orderType  出库类型
        //queryChannel  物流渠道
        //currentState  订单状态
        //queryIsMultiOrder  是否多单
        //queryTrackingStatus  物流状态
        //isOutOfStock: 是否缺货
        //isTransport: 是否转运
        $this->validate($request, [
            'warehouseId'         => 'nullable|integer',//仓库Id
            'queryMultiOrderId'   => 'nullable|string',//订单号/跟踪号
            'SKU'                 => 'nullable|string',//SKU/条码
            'queryContactName'    => 'nullable|string',//收件人
            'queryRefNo'          => 'nullable|string',//参考号
            //类型 出库单类型：outbound_order 一件代发单，customer_label 三方 面单上传，bill_to_third 三方 面单直连
            'orderType'           => 'nullable|string|in:outbound_order,customer_label,bill_to_third',
            'queryChannel'        => 'nullable|string',//物流渠道
            ///^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/ 这个格式 正则匹配
            'queryDateRange'      => 'nullable|string|regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/',//创建时间范围
            'erpName'             => 'required|string',//erp名称
            'currentState'        => 'nullable|string',//订单状态
            'queryIsMultiOrder'   => 'nullable|string',//是否多单
            'queryTrackingStatus' => 'nullable|string',//物流状态
            'isOutOfStock'        => 'nullable|bool',//是否缺货
            'isTransport'         => 'nullable|string',//是否转运
            'customChannel'       => 'nullable|string',//是否自提
        ], [
            'warehouseId.integer'         => '仓库Id必须是整数',
            'queryMultiOrderId.string'    => '订单号/跟踪号必须是字符串',
            'SKU.string'                  => 'SKU/条码必须是字符串',
            'queryContactName.string'     => '收件人必须是字符串',
            'queryRefNo.string'           => '参考号必须是字符串',
            'orderType.string'            => '出库单类型必须是字符串',
            'orderType.in'                => '出库单类型不合法',
            'queryChannel.string'         => '物流渠道必须是字符串',
            'erpName.required'            => 'ERP名称必须填写',
            'erpName.string'              => 'ERP名称必须是字符串',
            'currentState.string'         => '订单状态必须是字符串',
            'queryIsMultiOrder.string'    => '是否多单必须是字符串',
            'queryTrackingStatus.string'  => '物流状态必须是字符串',
            'isOutOfStock.bool'         => '是否缺货必须是字符串',
            'isTransport.string'          => '是否转运必须是字符串',
            'customChannel.string'        => '是否自提必须是字符串',
            'queryDateRange.date_range'        => '创建时间范围格式错误',
            'queryDateRange.nullable'     => '创建时间范围必须是字符串',
        ]);
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $data = $this->outboundOrdersService->index($request);

        return $this->response($data);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $orderId
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException
     * @throws LogicException
     * 查询出库单详情
     */
    public function show($orderId, Request $request): JsonResponse
    {
        $erpName = request('erpName');
        $this->validate($request, [
            'erpName' => 'required|string',
        ], [
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string'   => 'ERP名称必须是字符串',
        ]);
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $data = $this->outboundOrdersService->show($orderId, null);

        return $this->response($data);
    }

    /**
     * @param $erpOrderId
     * @return JsonResponse
     * @throws LogicException
     * 查询出库单详情-通过erpOrderId查询
     */
    public function erpShow($erpOrderId): JsonResponse
    {
        // 只支持店小秘的订单查询
        $data = $this->outboundOrdersService->show(null, $erpOrderId);
        return $this->response($data);
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param OutboundOrderRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function store(OutboundOrderRequest $request): JsonResponse
    {
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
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
                    $box['label_image_base64'] = $box['labelImageFile'];
                    $box['tracking_no'] = $box['trackingNo'];
                    $box['package_type'] = $box['packageType'];
                }
                $requestData['deliveries']['reference_1'] = $requestData['deliveries']['reference1'] ?? '';
                unset($requestData['deliveries']['reference1']);
                $this->outboundOrdersService->store($requestData, $orderType);
                break;
            # 三方 面单直连
            case ShippingOrder::TYPE_BILL_TO_THIRD:
                $orderType = ShippingOrder::TYPE_BILL_TO_THIRD;
                $erpName = $request->input('erpName', '');
                if (!User::isERPSupported($erpName)) {
                    throw new LogicException('不支持的ERP, 请联系客服');
                }
                // 字段格式转换
                foreach ($requestData['deliveries'] as &$deliveriesInfo) {
                    // box 里面需要包材
                    foreach ($deliveriesInfo['boxes'] as &$box) {
                        $box['package_type'] = $box['packageType'];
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
                throw new LogicException('不支持的出库单类型');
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
            if (isset($items[$item['id']])) {
                $items[$item['id']]['count'] += $item['count'];
            } else {
                $items[$item['id']] = $item;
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
     * @throws ValidationException 作废订单
     */
    public function destroy($orderId, Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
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
     * @throws ValidationException
     */
    public function updateTracking($trackingNo, Request $request): JsonResponse
    {
        \App\Helper::deprecatedLog('v3.updateTracking');
        // 验证下箱子里面的tracking_no参数是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $this->outboundOrdersService->updateTracking($trackingNo, $request->all());
        return $this->response();
    }


    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException|ValidationException
     * 获取物流信息
     */
    public function getTrackStatus(Request $request): JsonResponse
    {
        //验证器
        $this->validate($request, [
            'shippingChannelKey' => 'required|string',
            'trackId'            => 'required|string',
            'erpName'            => 'required|string',
        ], [
            'shippingChannelKey.required' => '渠道必须填写',
            'shippingChannelKey.string' => '渠道必须是字符串',
            'trackId.required'          => '订单号必须填写',
            'trackId.string'            => '订单号必须是字符串',
            'erpName.required'          => 'ERP名称必须填写',
            'erpName.string'            => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $shippingChannelKey = $request->json('shippingChannelKey');
        $trackId = $request->json('trackId');

        $order = OutboundOrder::where('tracking_no', $trackId)->first();
        if (!$order) {
            throw new LogicException('订单不存在');
        }

        $dhlChannelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX'];
        $osmChannelKeys = ['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        if (in_array($shippingChannelKey, array_merge($dhlChannelKeys, $osmChannelKeys))) {
            $channelKeys = $this->getChannelKeys();
            $company = $channelKeys[$shippingChannelKey];
            $result = LogisticsService::getTrackingStatusV2($company, $order->warehouse_id, $order->tracking_no);
            $data = [];
            if (isset($result[0]['event_cn_description']) && isset($result[0]['event_time'])) {
                $data['delivery_description'] = $result[0]['event_time'];
                $data['delivery_status'] = $result[0]['event_cn_description'];
            }
            return $this->response($data, 200);
        }

        throw new LogicException('渠道不可用 请选择其他渠道');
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
