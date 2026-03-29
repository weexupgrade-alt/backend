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
use App\OrderAddress;
use App\Services\Global\ImageService;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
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

    /**
     * @return JsonResponse
     * @throws LogicException
     * @throws ValidationException|ApiV3Exception
     * 入库单打印箱唛/装箱单
     * curl -X POST http://localhost:4000/v1/pdf/warehouse-entry-print -H "Content-Type: application/json" -d '{
     * "warehouseEntry": {
     * "user_id": "U12345",
     * "is_transport": true,
     * "entryId": "ENTRY999",
     * "boxes": [
     * {
     * "boxId": "BOX1",
     * "box_dns1d": "123456789",
     * "items": [
     * { "commodity": { "SKU": "SKU-001", "barCode": "BC-001" }, "count": 10 },
     * { "commodity": { "SKU": "SKU-002", "barCode": "BC-002" }, "count": 5 }
     * ]
     * }
     * ]
     * },
     * "address": {
     * "postal_code": "90210",
     * "phone": "555-1234",
     * "code": "WH-LA",
     * "street1": "123 Main St",
     * "city": "Los Angeles",
     * "state": "CA"
     * },
     * "type": "100*100"
     * }'
     */
    public function print($entryId, Request $request): JsonResponse
    {
        $request->validate(
            GeneralParameterValidationParams::validateErpName(),
            GeneralParameterValidationParams::validateErpNameMessage()
        );

        $warehouseEntry = InboundOrder::query()
            ->where('user_id', \auth()->id())
            ->where('entryId', $entryId)
            ->with(['boxes' => fn($q) => $q->orderBy('id', 'asc'), 'boxes.items.commodity', 'orders'])
            ->first();

        if (!$warehouseEntry) {
            throw new LogicException(Helper::trans('warehouse-entries.print.entry-deleted'));
        }

        $address = OrderAddress::warehouseAddress(Auth::user(), $warehouseEntry->warehouse_id);

        $warehouseEntry->entryId_dns1d = (string)($warehouseEntry->entryId);
        $warehouseEntry->boxes->each(function ($box) use ($warehouseEntry) {
            /** @phpstan-ignore-next-line */
            $box->box_dns1d = "{$warehouseEntry->entryId}.{$box->boxId}";
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });

        $type = $request->input('type', '100*100');

        // 草稿不缓存；非草稿且对应尺寸的 pdf_url 已存在则（不调用 file-service）
        if (
            $warehouseEntry->state !== InboundOrder::STATE_DRAFT &&
            !empty($warehouseEntry->pdf_url) &&
            is_array($warehouseEntry->pdf_url) &&
            !empty($warehouseEntry->pdf_url[$type])
        ) {
            return $this->response(['url' => Helper::ossUrl($warehouseEntry->pdf_url[$type])]);
        }

        $payload = [
            'warehouseEntry' => $warehouseEntry,
            'address' => $address,
            'type' => $type,
        ];
        $url = rtrim(config('services.zfiles.server_uri_js'), '/') . '/v1/pdf/warehouse-entry-print';
        try {
            $response = Http::timeout(30)->retry(3, 100)->post($url, $payload);
            if ($response->successful() && $response->json('url')) {
                $pdfUrl = $response->json('url');

                if ($warehouseEntry->state !== InboundOrder::STATE_DRAFT) {
                    $urls = is_array($warehouseEntry->pdf_url) ? $warehouseEntry->pdf_url : [];
                    $urls[$type] = Helper::ossPath($pdfUrl);
                    $warehouseEntry->syncOriginal();
                    $warehouseEntry->pdf_url = $urls;
                    $warehouseEntry->save();
                }

                return $this->response(['url' => $pdfUrl]);
            }
            Helper::writeLog('inbound_order_print', 'Print PDF failed. Response: ' . $response->body());
            // @codingStandardsIgnoreLine
            $message = "入库单打印失败,入库单ID: {$entryId}\n请求URL: {$url}\n响应状态: {$response->status()}\n响应内容: " . substr($response->body(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        } catch (\Exception $e) {
            Helper::writeLog('inbound_order_print', 'Print PDF failed. Exception: ' . $e->getMessage());
            // @codingStandardsIgnoreLine
            $message = "入库单打印失败,入库单ID: {$entryId}\n请求URL: {$url}\n异常信息: " . substr($e->getMessage(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        }

        throw new LogicException(Helper::trans('warehouse-entries.print.pdf-generation-failed'));
    }
}
