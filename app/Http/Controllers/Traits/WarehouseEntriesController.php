<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\WarehouseEntriesController\ChangeStateRequest;
use App\Http\Requests\Home\WarehouseEntriesController\StoreRequest;
use App\Http\Requests\Home\WarehouseEntriesController\UpdateBeforeShippingRequest;
use App\Http\Requests\Home\WarehouseEntriesController\UpdateRequest;
use App\Http\Requests\Traits\WarehouseEntriesController\IndexRequest;
use App\Http\Requests\Traits\WarehouseEntriesController\PrintRequest;
use App\Http\Requests\Traits\WarehouseEntriesController\ShowRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\InboundOrder\Store\StoreService;
use App\Services\Business\InboundOrder\Update\UpdateService;
use App\Services\Business\InboundOrder\Destroy\DestroyService;
use App\Services\Business\InboundOrder\ChangeState\ChangeStateService;
use App\Services\Business\InboundOrder\Print\PrintService;
use App\Services\Business\InboundOrder\Show\ShowService;
use App\Services\Business\InboundOrder\CountDetail\CountDetailService;
use App\Services\Business\InboundOrder\EntryDetail\EntryDetailService;
use App\Services\Business\InboundOrder\BatchStoreBox\BatchStoreBoxService;
use App\Services\Business\InboundOrder\BatchStore\BatchStoreService;
use App\Services\Business\InboundOrder\Index\IndexService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;
use Milon\Barcode\Facades\DNS1DFacade;

trait WarehouseEntriesController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('model', $this->getResourceModel());
        view()->share('modelName', $this->getResourceModelName());
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    /**
     * @desc 客户端头程单打印 - 无backendTask
     * @param $id
     * @param  PrintRequest  $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function print($id, PrintRequest $request)
    {
        $warehouseEntry = $this->getResourceQuery()
            ->with(['boxes' => fn($q) => $q->orderBy('id', 'asc'), 'boxes.items.commodity', 'orders'])
            ->find($id);

        if (!$warehouseEntry) {
            throw new LogicException(Helper::trans('warehouse-entries.print.entry-deleted'));
        }

        $address = OrderAddress::warehouseAddress(Auth::user(), $warehouseEntry->warehouse_id);

        $warehouseEntry->entryId_dns1d = (string)($warehouseEntry->entryId);
        $warehouseEntry->boxes->each(function ($box) use ($warehouseEntry) {
            $box->box_dns1d = "{$warehouseEntry->entryId}.{$box->boxId}";
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });

        $type = $request->input('type', '100*100');

        // 草稿每次打印都重新请求 file-service（不读缓存、不写 pdf_url）；非草稿且已有对应尺寸的 pdf_url 则直接返回，避免重复请求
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

                // 非草稿：同步生成成功后回写 pdf_url（临时属性非表字段，save 前 syncOriginal）
                if ($warehouseEntry->state !== InboundOrder::STATE_DRAFT) {
                    $urls = is_array($warehouseEntry->pdf_url) ? $warehouseEntry->pdf_url : [];
                    $urls[$type] = Helper::ossPath($pdfUrl);
                    $warehouseEntry->syncOriginal();
                    $warehouseEntry->pdf_url = $urls;
                    $warehouseEntry->save();
                }

                return $this->response(['url' => $pdfUrl]);
            }

            Helper::writeLog('warehouse_entry_print', 'Print PDF failed. Response: ' . $response->body());
            $message = "入库单打印失败,入库单ID: {$id}\n请求URL: {$url}\n响应状态: {$response->status()}\n响应内容: " . substr($response->body(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        } catch (\Exception $e) {
            Helper::writeLog('warehouse_entry_print', 'Print PDF failed. Exception: ' . $e->getMessage());
            $message = "入库单打印失败,入库单ID: {$id}\n请求URL: {$url}\n异常信息: " . substr($e->getMessage(), 0, 1000);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, Feishu::TAG_ASYNC);
        }

        throw new LogicException(Helper::trans('warehouse-entries.print.pdf-generation-failed'));
    }

    protected function dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry)
    {
//        $resourcesQuery->where('entryId', 'like', 'BA%');
        if ($isTransport) {
            $resourcesQuery->where('is_transport', $isTransport);
            if ($filterZeroBoxEntry) { // 过滤掉所有箱子都发完的 头程 #1443
                $resourcesQuery->whereHas('boxes', function ($q) {
                    $q->whereDoesntHave('order')
                        ->where('state', InboundOrderBox::STATE_CHECKED);
                });
            }
        }
        return $resourcesQuery;
    }

    protected function dealCommonQueries(Request $request)
    {
        $entryId = $request->input('entryId', null);
        $isTransport = $request->input('isTransport');
        $filterZeroBoxEntry = $request->input('filterZeroBoxEntry', false); // 用来和 isTransport 一起过滤掉没有箱子的入库单
        $isOfficialShipper = $request->input('isOfficialShipper');
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('trackingNumber');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        $resourcesQuery = $this->getResourceQuery()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id)
            ->with([
                'sfInboundOrder'
            ])
            ->excludeImporting();// 排除导入中的数据

        $resourcesQuery = $this->dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry);

        if ($isOfficialShipper == 'true') {
            $resourcesQuery->where('is_official_shipper', true);
        } elseif ($isOfficialShipper == 'false') {
            $resourcesQuery->where('is_official_shipper', false);
        }

        if ($entryType) {
            $resourcesQuery->where('entry_type', $entryType);
        }

        // 批量查询entryId ASN编码
        if ($entryId) {
            $queryEntryIds = explode(',', $entryId);

            if (count($queryEntryIds) > 1) {
                $resourcesQuery->where(function ($_query) use ($queryEntryIds) {
                    $_query->orWhereIn('entryId', $queryEntryIds);
                });
            } else {
                $qEntryId = array_pop($queryEntryIds);
                $resourcesQuery->where(function ($_query) use ($qEntryId) {
                    $_query->orWhere('entryId', $qEntryId);
                });
            }
        }

        if ($trackingNumber) {
            $queryTrackingNumbers = explode(',', $trackingNumber);

            if (count($queryTrackingNumbers) > 1) {
                $resourcesQuery->where(function ($_query) use ($queryTrackingNumbers) {
                    $_query->orWhereIn('trackingNumber', $queryTrackingNumbers);
                });
            } else {
                $qTrackingNumber = array_pop($queryTrackingNumbers);
                $resourcesQuery->where(function ($_query) use ($qTrackingNumber) {
                    $_query->orWhere('trackingNumber', $qTrackingNumber);
                });
            }
        }

        // 批量SKU/条码
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCodes = array_filter(array_map('trim', explode(',', $multiSkuOrBarCode)));

            if (!empty($multiSkuOrBarCodes)) {
                if (count($multiSkuOrBarCodes) == 1 && SfTools::isSfUser()) {// 顺丰用户-单个 SKU 查询- 允许模糊查询
                    $singleSKU = array_values($multiSkuOrBarCodes)[0];
                    $commodityIds = Commodity::query();
                    $commodityIds = SfCommodity::sFBySKU($commodityIds, $singleSKU);
                    $commodityIds = $commodityIds->orWhere('barCode', $singleSKU)->pluck('id');
                } else {
                    $commodityIds = Commodity::query()
                        ->where(function ($query) use ($multiSkuOrBarCodes) {
                            $query->whereIn('SKU', $multiSkuOrBarCodes)
                                ->orWhereIn('barCode', $multiSkuOrBarCodes);
                        })
                        ->pluck('id');
                }
                if ($commodityIds->isEmpty()) {
                    // 如果传了值，但数据库中没查到匹配的 SKU/barCode，则返回空结果
                    $resourcesQuery->whereRaw('1 = 0');
                } else {
                    $resourcesQuery->whereHas('boxes.items', function ($query) use ($commodityIds) {
                            $query->whereIn('commodity_id', $commodityIds);
                    });
                }
            }
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['entryId', 'trackingNumber'], ['multiSkuOrBarCode']);

        // 用户在创建转运订单时，查询转运头程不限制时间（无自定义时间时才生效）
        if ($filterZeroBoxEntry && $isTransport && !$queryDateRange) {
            $shouldApply = false;
            $indexFrom = null;
            $indexTo = null;
            $exportFrom = null;
            $exportTo = null;
        }

        if ($shouldApply && $indexFrom && $indexTo) {
            $resourcesQuery->whereBetween('created_at', [$indexFrom, $indexTo]);
        }

        return [
            $resourcesQuery,
            [
                'indexFrom' => $indexFrom,
                'indexTo' => $indexTo,
                'exportFrom' => $exportFrom,
                'exportTo' => $exportTo,
                'applyIndex' => $shouldApply,
            ],
        ];
    }

    public function index(IndexRequest $request)
    {
        [$resourcesQuery, $timeRanges] = $this->dealCommonQueries($request);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $data = [
            'request' => $request,
            'baseQuery' => $resourcesQuery,
            'warehouseId' => $warehouseId,
        ];

        $service = IndexService::getService('client_index', $data);
        $service->setTimeRanges($timeRanges);
        $result = $service->handle();

        if ($request->input('getIds') === true) {
            return $result;
        }

        if ($request->input('getExportList') === true) {
            return $result;
        }

        if (is_array($result) && isset($result['data'])) {
            return $this->response($result);
        }

        if (is_array($result)) {
            return $this->response($result);
        }

        return $result;
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return JsonResponse
     */
    protected function spreadBatchCommonDeal(Request $request, $state, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();  //也可能是为了记录在task中，和实际搜索无关。
        [$query] = $this->dealCommonQueries($request);
        if ($state == 'user_shipping') {
            // 用户看到的运输中状态
            $query->shipping();
        } else {
            $query->where('state', $state);
        }

        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException(Helper::trans('warehouse-entries.index.targets-too-many', ['count' => $totalTargetNum]));
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, Auth::user(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function create()
    {
        return $this->response([
            'data' => $this->getCommodities(),
            'meta' => [
                'createUrl' => route($this->routeNameSpace() . '.store'),
                'uploadUrl' => route($this->routeNameSpace() . '.batch-store'),
                'redirectUrl' => route($this->routeNameSpace() . '.index'),
            ],
        ]);
    }

    public function changeState(ChangeStateRequest $request)
    {
        try {
            $data = $request->validated();

            $service = ChangeStateService::getService('client_change_state', $data);
            $result = $service->handle();

            return $this->response([], $result['message'] ?? null);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    protected function getCommodities()
    {
        return Auth::user()->commodities()->withoutDisabled()->get();
    }

    /**
     * @throws LogicException
     * 头程单异步导入
     */
    public function batchStore(Request $request): JsonResponse
    {
        $data = [
            'file' => $request->file('file'),
        ];

        $response = BatchStoreService::getService('client_batch_store', $data)->handle();

        return $this->response($response);
    }

    public function store(StoreRequest $request)
    {
        $data = $request->all();

        $service = StoreService::getService('inbound_order', $data);
        $service->handle();

        return $this->response();
    }

    public function update(UpdateRequest $request)
    {
        $data = $request->all();

        $service = UpdateService::getService('client_update', $data);
        $service->handle();

        return $this->response();
    }

    // 已预约前修改
    public function updateBeforeShipping(UpdateBeforeShippingRequest $request)
    {
        $data = $request->validated();

        $service = UpdateService::getService('update_before_shipping', $data);
        $service->handle();

        return $this->response();
    }

    public function show($id, ShowRequest $request)
    {
        $exportExcel = \request()->input('exportExcel') === 'true';

        $data = [
            'id' => $id,
            'exportExcel' => $exportExcel,
        ];

        $result = ShowService::getService('client_show', $data)->handle();

        if ($exportExcel) {
            return $this->response($result);
        }

        return $this->response($result);
    }

    public function countDetail(Request $request, $id)
    {
        $data = [
            'id' => $id,
        ];

        $result = CountDetailService::getService('client_count_detail', $data)->handle();

        if (!$result['success']) {
            return $this->response([], $result['message'], $result['code']);
        }

        return $this->response($result['data']);
    }

    public function entryDetail($id)
    {
        $data = [
            'id' => $id,
        ];

        $result = EntryDetailService::getService('client_entry_detail', $data)->handle();

        return $this->response($result);
    }

    public function destroy($id, Request $request)
    {
        $data = [
            'id' => $id,
            'modelName' => $this->getResourceModelName(),
        ];

        $service = DestroyService::getService('inbound_order', $data);
        $service->handle();

        return $this->response();
    }

    protected function chainResourceQuery($query)
    {
        return $query->where('user_id', Auth::user()->id);
    }

    protected function getResourceModelName()
    {
        return InboundOrder::class;
    }

    protected function routeNameSpace()
    {
        return 'home.warehouse-entries';
    }

    protected function getCommodityModelName()
    {
        return Commodity::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return InboundOrderBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return InboundOrderBoxItem::class;
    }

    /**
     * 入库单批量导入装箱单
     */
    public function batchStoreBox(Request $request)
    {
        $data = [
            'file' => $request->file('file'),
        ];

        $result = BatchStoreBoxService::getService('client_batch_store_box', $data)->handle();

        if (!$result['success']) {
            return $this->response([
                'success' => false,
                'errorFileUrl' => $result['errorFileUrl']
            ], null, $result['code']);
        }

        return $this->response([
            'success' => true,
            'data' => $result['data']
        ]);
    }
}
