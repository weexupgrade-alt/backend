<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseEntries\ChangeStateRequest;
use App\Http\Requests\Admin\WarehouseEntries\DestoryRequest;
use App\Http\Requests\Admin\WarehouseEntries\EntryDetailRequest;
use App\Http\Requests\Admin\WarehouseEntries\PdaPutAwayRequest;
use App\Http\Requests\Admin\WarehouseEntries\UpdateRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\IndexRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\PrintRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\SearchRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\ShowRequest;
use App\InboundOrder;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\InboundOrder\Update\UpdateService;
use App\Services\Business\InboundOrder\Destroy\DestroyService;
use App\Services\Business\InboundOrder\ChangeState\ChangeStateService;
use App\Services\Business\InboundOrder\Index\IndexService;
use App\Services\Business\InboundOrder\Print\PrintService;
use App\Services\Business\InboundOrder\CountDetail\CountDetailService;
use App\Services\Business\InboundOrder\EntryDetail\EntryDetailService;
use App\Services\Business\InboundOrder\Search\SearchService;
use App\Services\Business\InboundOrder\Show\ShowService;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait AdminWarehouseEntriesController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    protected function getResourceModelName()
    {
        return InboundOrder::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entries';
    }

    protected function dealCommonQueries(Request $request)
    {
        $entryId = $request->input('entryId', null);
        $userId = $request->input('userId', null);
        $isTransport = $request->input('isTransport');
        $isOfficialShipper = $request->input('isOfficialShipper');
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('trackingNumber');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        $resourcesQuery = $this->getResourceQuery()
            ->where('id', '>', 0)
            ->where('warehouse_id', $warehouseId)
            ->with([
                'reservation:id,start_at,reservable_id,reservable_type',
                'items:count,real_count,mounted_count',
                'sfInboundOrder',
            ])
            ->excludeImporting();// 排除导入中的数据

        $resourcesQuery = $this->dealBulkQuery($resourcesQuery, $isTransport, false);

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

        // 批量查询trackingNumber 运单号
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
                $commodityIds = Commodity::query()
                    ->where(function ($query) use ($multiSkuOrBarCodes) {
                        $query->whereIn('SKU', $multiSkuOrBarCodes)
                            ->orWhereIn('barCode', $multiSkuOrBarCodes);
                    })
                    ->pluck('id');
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

        if (isset($userId)) {
            $resourcesQuery->where('user_id', $userId);
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['entryId', 'trackingNumber'], ['multiSkuOrBarCode']);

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

    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        [$resourcesQuery, $timeRanges] = $this->dealCommonQueries($request);

        $data = [
            'request' => $request,
            'baseQuery' => $resourcesQuery,
        ];

        $service = IndexService::getService('admin_index', $data);
        if (isset($timeRanges['indexFrom']) && isset($timeRanges['indexTo'])) {
            $service->setTimeRanges($timeRanges);
        }
        $result = $service->handle();

        if ($request->input('getIds') === true) {
            return $result;
        }

        if ($request->input('getExportList') === true) {
            return $result;
        }

        if (is_object($result) && method_exists($result, 'paginate')) {
            return $this->response([
                'data' => $result,
            ]);
        }

        return $this->response($result);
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
        $query->where('state', $state);

        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException(Helper::trans('admin-warehouse-entries.spread-batch-common-deal.targets-too-many', [
                    'count' => $totalTargetNum
                ]));
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function show($id, ShowRequest $request)
    {
        $exportExcel = \request()->input('exportExcel') === 'true';

        $data = [
            'id' => $id,
            'query' => $this->getResourceQuery(),
            'exportExcel' => $exportExcel,
        ];

        $result = ShowService::getService('admin_show', $data)->handle();

        if ($exportExcel) {
            return $this->response([
                'res' => $result['res'],
                'taskName' => $result['taskName'],
                'id' => $result['id']
            ]);
        }

        return $this->response($result);
    }

    public function showOneBox($id, $boxId)
    {
        $data = [
            'id' => $id,
            'boxId' => $boxId,
            'query' => $this->getResourceQuery(),
        ];

        $result = ShowService::getService('admin_show_one_box', $data)->handle();

        return $this->response($result);
    }

    /**
     * @throws LogicException
     */
    public function search(SearchRequest $request)
    {
        $data = $request->all();

        $service = SearchService::getService('admin_search', $data);
        $result = $service->handle();

        if ($result['type'] === 'show') {
            return $this->show($result['id'], new ShowRequest());
        } else {
            return $this->showOneBox($result['id'], $result['boxId']);
        }
    }

    /**
     * @desc 管理端头程单打印 - 无backendTask
     * @param                $id
     * @param  PrintRequest  $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function print($id, PrintRequest $request)
    {
        $data = [
            'id' => $id,
        ];

        $result = PrintService::getService('admin_print', $data)->handle();

        return $this->response($result);
    }

    public function update(UpdateRequest $request)
    {
        $requestData = $request->all();

        $service = UpdateService::getService('admin_update', $requestData);
        $service->handle();

        return $this->response();
    }

    /**
     * @throws LogicException
     */
    public function destroy(DestoryRequest $request)
    {
        $data = $request->validated();
        $data['modelName'] = \App\InboundOrder::class;

        $service = DestroyService::getService('inbound_order', $data);
        $service->handle();

        return $this->response();
    }

    /**
     * @throws LogicException
     */
    public function changeState(ChangeStateRequest $request)
    {
        $data = $request->validated();

        $service = ChangeStateService::getService('admin_change_state', $data);
        $result = $service->handle();

        return $this->response([], $result['message'] ?? null);
    }

    // 大宗入库单详情，询问张亮后，会给下面那个 entryDetail 两者合二为一
    public function countDetail(Request $request, $id)
    {
        $data = [
            'id' => $id,
        ];

        $result = CountDetailService::getService('admin_count_detail', $data)->handle();

        if (!$result['success']) {
            return $this->response([], $result['message'], $result['code']);
        }

        return $this->response($result['data']);
    }

    // 小包入库单详情
    public function entryDetail($id, EntryDetailRequest $request)
    {
        $data = [
            'id' => $id,
        ];

        $result = EntryDetailService::getService('admin_entry_detail', $data)->handle();

        return $this->response($result);
    }

    /**
     * pda 上架接口
     */
    public function pdaPutAway(PdaPutAwayRequest $request)
    {
        $requestData = $request->all();

        $service = PutAwayService::getService('pda_put_away', $requestData);
        $res = $service->handle();

        return $this->response($res);
    }

    // 上架接口
    public function doPutAway(Request $request)
    {
        $requestData = $request->all();

        $id = $request->input('id');
        /** @var InboundOrder $entry */
        $entry = $this->findResourceById($id);

        /** @var bool|null $isTransport */
        $isTransport = $entry->is_transport ?? null;
        $type = $isTransport ? 'inbound_transport_put_away' : 'inbound_put_away';

        $service = PutAwayService::getService($type, $requestData);
        $res = $service->handle();

        return $this->response($res);
    }

    protected function dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry)
    {
//        $resourcesQuery->where('entryId', 'like', 'BA%');
        if ($isTransport) {
            $resourcesQuery->where('is_transport', $isTransport);
            if ($filterZeroBoxEntry) { // 过滤掉所有箱子都发完的 头程 #1443
                $resourcesQuery->whereHas('boxes', function ($q) {
                    $q->whereDoesntHave('order');
                });
            }
        }
        return $resourcesQuery;
    }
}
