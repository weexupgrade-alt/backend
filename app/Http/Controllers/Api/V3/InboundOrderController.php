<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Helper;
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
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException|ValidationException
     * 创建入库单
     */
    public function store(Request $request): JsonResponse
    {
        $requestData = $this->validateRequest($request);
        $this->inboundOrderService->store($requestData);
        return $this->response();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/12
     * @param Request $request
     * @return JsonResponse 头程入库单列表
     * 入库单列表
     * @throws ValidationException|LogicException
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'erpName'           => 'required|string',
            //逗号隔开的入库单ID 不能超过50个
            'entryId'          => 'string',
            'warehouseId'       => 'integer',
            'entryType'         => 'string',
            'state'             => 'string',
            'trackingNumber'    => 'string',
            //2024-12-01 - 2024-12-08 这个格式
            ///^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/ 这个格式 正则匹配
            'queryDateRange'      => 'nullable|string|regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/',//创建时间范围
            'IsTransport'        => 'boolean',
            'filterZeroBoxEntry' => 'boolean',
            'isOfficialShipper' => 'boolean',
        ], [
            'erpName.required'          => 'ERP名称必须填写',
            'erpName.string'            => 'ERP名称必须是字符串',
            'entryId.string'           => '入库单ID必须是字符串',
            'warehouseId.integer'       => '仓库ID必须是整数',
            'entryType.string'          => '发货类型必须是字符串',
            'trackingNumber.string'     => '运单号或柜号必须是字符串',
            'queryDateRange.string'     => '创建时间范围必须是字符串',
            'queryDateRange.date_range' => '创建时间范围格式错误',
        ]);
        $entryId = $request->input('entryId', null);
        if (isset($entryId)) {
            $entryId = explode(',', $entryId);
            if (count($entryId) > 50) {
                throw new LogicException('入库单ID不能超过50个');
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
        $this->validate($request, [
            'isOfficialShipper'     => 'required',
            'trackingNumber'        => 'required_if:isOfficialShipper,false',
            'commercialInvoiceFile' => 'required_if:isOfficialShipper,true|string',
            'customsFileFile'       => 'required_if:isOfficialShipper,true|string',
            'packingListFile'       => 'required_if:isOfficialShipper,true|string',
            'entryType'             => 'required',
            'erpName'               => 'required|string',
            'boxes'                 => 'required|array',
            'boxes.*.boxId'         => 'required|integer',
            'boxes.*.items'         => 'required|array',
            'boxes.*.items.*.id'    => 'required|integer',
            'boxes.*.items.*.count' => 'required|integer|min:1',
        ], [
            'isOfficialShipper.required'        => '是否至美通承运必填，请核对',
            'trackingNumber.required_if'        => '运单号/柜号必填，请核对',
            'commercialInvoiceFile.required_if' => 'Commercial Invoice必填',
            'customsFileFile.required_if'       => 'Customs File必填',
            'packingListFile.required_if'       => 'Packing List必填',
            'entryType.required'                => '发货类型必填',
            'erpName.required'                  => 'ERP名称必须填写',
            'erpName.string'                    => 'ERP名称必须是字符串',
            'boxes.required'                    => '箱子数据必填',
            'boxes.*.boxId.required'            => '箱子ID必填',
            'boxes.*.items.required'            => '箱子商品必填',
            'boxes.*.items.*.id.required'       => '商品ID必填',
            'boxes.*.items.*.count.required'    => '商品数量必填',
            'boxes.*.items.*.id.integer'        => '商品ID必须是整数',
            'boxes.*.items.*.count.integer'     => '商品数量必须是整数',
            'boxes.*.items.*.count.min'         => '商品数量必须大于0',
        ]);
        $params = $request->all();
        $isOfficial = $request->input('isOfficialShipper', null);
        $entryType = $request->input('entryType');
        $trackingNumber = Helper::removeBlank($request->input('trackingNumber'));
        $commercialInvoiceFile = $request->input('commercialInvoiceFile');
        $packingListFile = $request->input('packingListFile');
        $customsFileFile = $request->input('customsFileFile');
        $isTransport = $request->input('isTransport', false);
        $remark = $request->input('remark', '');
        $erpName = $request->input('erpName', '');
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
            if (!isset($first['id']) || !isset($first['count'])) {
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
                    'id'    => $item->first()['id'],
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
            'is_transport'           => (bool)$isTransport
        ];
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException 更新入库单
     */
    public function update($entryId, Request $request): JsonResponse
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
