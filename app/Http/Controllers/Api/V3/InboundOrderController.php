<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Api\V3\InboundOrderIndexRequest;
use App\Http\Requests\Api\V3\InboundOrderRequest;
use App\InboundOrder;
use App\Services\InterfaceV3\InboundOrderService;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InboundOrderController extends ApiController
{
    protected InboundOrderService $inboundOrderService;

    public function __construct(
        InboundOrderService $inboundOrderService,
    ) {
        $this->inboundOrderService = $inboundOrderService;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param InboundOrderRequest $request
     * @return JsonResponse
     * @throws LogicException|ValidationException
     * 创建入库单
     */
    public function store(InboundOrderRequest $request): JsonResponse
    {
        $requestData = $this->validateRequest($request);
        $this->inboundOrderService->store($requestData);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/12
     * @param InboundOrderIndexRequest $request
     * @return JsonResponse 头程入库单列表
     * 入库单列表
     * @throws ValidationException|LogicException
     */
    public function index(InboundOrderIndexRequest $request): JsonResponse
    {
        $multiEntryId = $request->input('entryId');
        if (isset($multiEntryId)) {
            $multiEntryId = explode(',', $multiEntryId);
            if (count($multiEntryId) > 50) {
                throw new LogicException('入库单ID不能超过50个');
            }
        }
        $multiTrackingNumbers = $request->input('multiTrackingNumbers');
        if (isset($multiTrackingNumbers)) {
            $multiTrackingNumbers = explode(',', $multiTrackingNumbers);
            if (count($multiTrackingNumbers) > 50) {
                throw new LogicException('运单号或柜号不能超过50个');
            }
        }
        $erpName = $request->input('erpName', '');
        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }
        $inboundOrderList = $this->inboundOrderService->index($request);
        return $this->response($inboundOrderList);
    }

    /**
     * @throws LogicException
     * @throws ValidationException
     * 参数校验，返回校验后的数据
     */
    public function validateRequest($request): array
    {
        $params = $request->all();
        $isOfficial = $request->input('isOfficialShipper', null);
        $entryType = $request->input('entryType');
        $trackingNumber = Helper::removeBlank($request->input('trackingNumber'));
        $commercialInvoiceFile = $request->input('commercialInvoiceFileBase64');
        $packingListFile = $request->input('customsFileBase64');
        $customsFileFile = $request->input('packingListFileBase64');
        $isTransport = $request->input('isTransport', false);
        $remark = $request->input('remark', '');
        $erpName = $request->input('erpName', '');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        if (!User::isERPSupported($erpName)) {
            throw new LogicException('不支持的ERP, 请联系客服');
        }

        $boxes = $params['boxes'];
        //处理$isOfficial为字符串
        $isOfficial = $isOfficial == 'true';
        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new LogicException('不支持的发货类型，请核对');
        }
        $boxes = collect($boxes)->filter(function ($value) {
            if (!isset($value['items']) || count($value['items']) < 1) {
                return false;
            }
            $first = $value['items'][0];
            if (!isset($first['commodityId']) || !isset($first['count'])) {
                return false;
            }
            return true;
        })->all();

        if (count($boxes) < 1) {
            throw new LogicException(__("exceptions.box-required"));
        }
        //每个箱子中有相同的产品id 则合并
        $boxes = collect($boxes)->map(function ($value) {
            $items = collect($value['items'])->groupBy('id')->map(function ($item) {
                return [
                    'id'    => $item->first()['commodityId'],
                    'count' => $item->sum('count')
                ];
            })->values()->all();
            $value['items'] = $items;
            return $value;
        })->all();
        // base64转文件
        if ($commercialInvoiceFile) {
            $commercialInvoiceFile = $this->inboundOrderService->base64toOssUrl(
                $commercialInvoiceFile,
                'commercial-invoice'
            );
        }
        if ($packingListFile) {
            $packingListFile = $this->inboundOrderService->base64toOssUrl($packingListFile, 'packing-list');
        }
        if ($customsFileFile) {
            $customsFileFile = $this->inboundOrderService->base64toOssUrl($customsFileFile, 'customs-file');
        }
        return [
            'is_official_shipper'    => $isOfficial,
            'entry_type'             => $entryType,
            'trackingNumber'         => $trackingNumber,
            'commercial_invoice_url' => $commercialInvoiceFile,
            'packing_list_url'       => $packingListFile,
            'customs_file_url'       => $customsFileFile,
            'boxes'                  => $boxes,
            'remark'                 => $remark,
            'is_transport'           => (bool)$isTransport,
            'warehouse_id'           => $warehouseId
        ];
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param InboundOrderRequest $request
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException 更新入库单
     */
    public function update($entryId, InboundOrderRequest $request): JsonResponse
    {
        $requestData = $this->validateRequest($request);
        $this->inboundOrderService->update($entryId, $requestData);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param Request $request
     * @return JsonResponse
     * 查询入库单详情
     * @throws LogicException
     * @throws ValidationException
     */
    public function show($entryId, Request $request): JsonResponse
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
        $inboundOrderInfo = $this->inboundOrderService->show($entryId);
        return $this->response($inboundOrderInfo);
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException 删除入库单
     * @throws ValidationException
     */
    public function destroy($entryId, Request $request): JsonResponse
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
        $this->inboundOrderService->destroy($entryId);
        return $this->response();
    }
}
