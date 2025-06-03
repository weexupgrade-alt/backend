<?php

namespace App\Http\Controllers\Api\V3;

use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V3\Services\InboundOrderService;
use App\Http\Requests\Api\V3\InboundOrderIndexRequest;
use App\Http\Requests\Api\V3\InboundOrderRequest;
use App\InboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
     * 创建入库单
     * @throws ApiV3Exception
     * @throws LogicException
     * @throws ValidationException
     */
    public function store(InboundOrderRequest $request): JsonResponse
    {
        $requestData = $this->validateRequest($request);
        $res = $this->inboundOrderService->store($requestData);
        return $this->response($res);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/12
     * @param InboundOrderIndexRequest $request
     * @return JsonResponse 头程入库单列表
     * 入库单列表
     * @throws ApiV3Exception
     */
    public function index(InboundOrderIndexRequest $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $multiEntryId = $request->input('entryId');
        if (isset($multiEntryId)) {
            $multiEntryId = explode(',', $multiEntryId);
            if (count($multiEntryId) > 50) {
                throw new ApiV3Exception(Helper::trans('v3.inbound-order.index.entry-id-exceed-limit'));
            }
        }
        $multiTrackingNumbers = $request->input('multiTrackingNumbers');
        if (isset($multiTrackingNumbers)) {
            $multiTrackingNumbers = explode(',', $multiTrackingNumbers);
            if (count($multiTrackingNumbers) > 50) {
                throw new ApiV3Exception(Helper::trans('v3.inbound-order.index.tracking-number-exceed-limit'));
            }
        }
        $inboundOrderList = $this->inboundOrderService->index($request);
        return $this->response($inboundOrderList);
    }

    /**
     * @throws LogicException
     * @throws ValidationException|ApiV3Exception
     * 参数校验，返回校验后的数据
     */
    public function validateRequest($request): array
    {
        $params = $request->all();
        $isOfficial = $request->input('isOfficialShipper', null);
        $entryType = $request->input('entryType');
        $loadType = $request->input('loadType');
        $trackingNumber = Helper::removeBlank($request->input('trackingNumber'));
        $commercialInvoiceFile = $request->input('commercialInvoiceFileBase64');
        $packingListFile = $request->input('customsFileBase64');
        $customsFileFile = $request->input('packingListFileBase64');
        $isTransport = $request->input('isTransport', false);
        $remark = $request->input('remark', '');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $boxes = $params['boxes'];
        //处理$isOfficial为字符串
        $isOfficial = $isOfficial == 'true';
        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new ApiV3Exception(Helper::trans('v3.inbound-order.validate.unsupported-entry-type'));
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
            throw new ApiV3Exception(Helper::trans("exceptions.box-required"));
        }
        //每个箱子中有相同的产品id 则合并
        $boxes = collect($boxes)->map(function ($value) {
            $items = collect($value['items'])->groupBy('commodityId')->map(function ($item) {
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
            'load_type'              => $loadType,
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
     * @throws ValidationException|ApiV3Exception 更新入库单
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
     * @throws ValidationException|ApiV3Exception
     */
    public function show($entryId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $inboundOrderInfo = $this->inboundOrderService->show($entryId);
        return $this->response($inboundOrderInfo);
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param Request $request
     * @return JsonResponse
     * @throws ValidationException|ApiV3Exception
     */
    public function destroy($entryId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );
        $this->inboundOrderService->destroy($entryId);
        return $this->response();
    }
}
