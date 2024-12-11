<?php

namespace App\Http\Controllers\Api\V3;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Api\V3\OutboundOrderBillToThirdRequest;
use App\Http\Requests\Api\V3\OutboundOrderCustomerLabelRequest;
use App\Http\Requests\Api\V3\OutboundOrderRequest;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\InterfaceV3\OutboundOrdersService;
use App\Services\Logistics\LogisticsService;
use App\ShippingChannel;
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
        $this->validate($request, [
            'warehouseId' => 'nullable|integer',
            'from'        => 'nullable|date',
            'to'          => 'nullable|date',
            'orderIds'    => 'nullable|string',
            'erpName'     => 'required|string',
        ], [
            'warehouseId.integer' => '仓库ID必须是整数',
            'from.date'           => '开始时间必须是日期',
            'to.date'             => '结束时间必须是日期',
            'orderIds.string'     => '订单ID必须是字符串',
            'erpName.required'    => 'ERP名称必须填写',
            'erpName.string'      => 'ERP名称必须是字符串',
        ]);
        $warehouseId = $request->input('warehouseId');
        $startDate = $request->input('from');
        $endDate = $request->input('to');
        $orderIds = $request->input('orderIds');
        $erpName = request('erpName');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $data = $this->outboundOrdersService->index(
            $warehouseId,
            $startDate,
            $endDate,
            $orderIds,
            $request
        );

        return response()->json($data);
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
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $data = $this->outboundOrdersService->show($orderId, null);

        return response()->json($data);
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
        return response()->json($data);
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param OutboundOrderRequest $request
     * @return JsonResponse
     * @throws LogicException 创建一件代发出库单
     * @throws ValidationException
     */
    public function store(OutboundOrderRequest $request): JsonResponse
    {
        // 一件代发出库单
        $orderType = ShippingOrder::TYPE_OUTBOUND_ORDER;
        $requestData = $request->validated();
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        //items 数组下的商品id 重复的 叠加数量
        $requestData['items'] = $this->mergeBoxItems($requestData['items']);
        $this->outboundOrdersService->store($requestData, $orderType);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param OutboundOrderCustomerLabelRequest $request
     * @return JsonResponse
     * @throws LogicException 创建平台自提（上传）出库单
     * @throws ValidationException
     */
    public function storeCustomerLabel(OutboundOrderCustomerLabelRequest $request): JsonResponse
    {
        $orderType = ShippingOrder::TYPE_CUSTOMER_LABEL;
        $requestData = $request->validated();
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        //字段格式转换
        foreach ($requestData['boxes'] as &$box) {
            $box['label_image_base64'] = $box['labelImageFile'];
            $box['tracking_no'] = $box['trackingNo'];
            $box['package_type'] = $box['packageType'];
            unset($box['labelImageFile'], $box['trackingNo'], $box['packageType']);
        }
        $requestData['deliveries']['reference_1'] = $requestData['deliveries']['reference1'] ?? '';
        unset($requestData['deliveries']['reference1']);
        $this->outboundOrdersService->store($requestData, $orderType);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param OutboundOrderBillToThirdRequest $request
     * @return JsonResponse
     * @throws LogicException 创建平台自提（上传）出库单
     * @throws ValidationException
     */
    public function storeBillToThird(OutboundOrderBillToThirdRequest $request): JsonResponse
    {
        $orderType = ShippingOrder::TYPE_BILL_TO_THIRD;
        $requestData = $request->validated();
        $this->validate($request, [
            'erpName'      => 'required|string',
        ], [
            'erpName.required'      => 'ERP名称必须填写',
            'erpName.string'        => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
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
            if (isset($boxArr[$item['id']])) {
                $boxArr[$item['id']]['count'] += $item['count'];
            } else {
                $boxArr[$item['id']] = $item;
            }
        }
        return array_values($items);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException
     * 取消出库单
     */
    public function cancel(Request $request): JsonResponse
    {
        $this->validate($request, [
            'orderIds' => 'required|array',
            'erpName' => 'required|string',
        ], [
            'orderIds.required' => '订单ID必须填写',
            'orderIds.array'    => '订单ID必须是数组',
            'erpName.required'  => 'ERP名称必须填写',
            'erpName.string'   => 'ERP名称必须是字符串',
        ]);
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $orderIds = $request->input('orderIds');
        $this->outboundOrdersService->cancel($orderIds);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $id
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
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $this->outboundOrdersService->cancel([$orderId]);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param Request $request
     * @return JsonResponse
     * 更新Tracking
     * @throws LogicException
     * @throws ValidationException
     */
    public function updateTracking(Request $request): JsonResponse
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
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $this->outboundOrdersService->updateTracking($request->all());
        return response()->json();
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
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }
        $shippingChannelKey = $request->json('shippingChannelKey');
        $trackId = $request->json('trackId');

        $order = OutboundOrder::where('tracking_no', $trackId)->first();
        if (!$order) {
            throw new LogicException('订单不存在');
        }

        $uspsChannelKeys = ['ZIPTO_PS', 'ZIPTO_LTWT', 'USPS_PM'];
        $dhlChannelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX'];
        $osmChannelKeys = ['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        if (in_array($shippingChannelKey, $uspsChannelKeys)) {
            $trackId = $order->tracking_no;
            $parmas = '<?xml version="1.0" encoding="UTF-8" ?><TrackRequest USERID="890PACIF5742"><TrackID ID="' . $trackId . '"></TrackID></TrackRequest>';
            $url = 'http://production.shippingapis.com/ShippingAPI.dll?API=TrackV2&xml=' . urlencode($parmas);

            $res = file_get_contents($url);

            $xml_parser = xml_parser_create();
            if (!xml_parse($xml_parser, $res, true)) {
                throw new LogicException('暂无物流信息');
            }

            $xml = simplexml_load_string($res);
            if (isset($xml->TrackInfo->Error)) {
                throw new LogicException('暂无物流信息');
            }

            $res = [];
            if (isset($xml->TrackInfo->TrackDetail)) {
                $res = (array)$xml->TrackInfo->TrackDetail;
            }
            $summary = (array)$xml->TrackInfo->TrackSummary;
            if (isset($summary[0])) {
                array_unshift($res, $summary[0]);
            }
            $res = array_reverse($res);
            $data['delivery_description'] = $res[0];
            $data['delivery_status'] = $res[0];
            return response()->json($data, 200);
        }

        if (in_array($shippingChannelKey, array_merge($dhlChannelKeys, $osmChannelKeys))) {
            $channelKeys = $this->getChannelKeys();
            $company = $channelKeys[$shippingChannelKey];
            $result = LogisticsService::getTrackingStatusV2($company, $order->warehouse_id, $order->tracking_no);
            $data = [];
            if (isset($result[0]['event_cn_description']) && isset($result[0]['event_time'])) {
                $data['delivery_description'] = $result[0]['event_time'];
                $data['delivery_status'] = $result[0]['event_cn_description'];
            }
            return response()->json($data, 200);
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
