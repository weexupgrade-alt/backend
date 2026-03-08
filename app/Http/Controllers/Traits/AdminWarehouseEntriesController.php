<?php

namespace App\Http\Controllers\Traits;

use App\AdminUser;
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
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Rules\SnowflakeId;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderHostShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderShowWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\InboundOrder\Update\UpdateService;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\External\WeChatService;
use App\Services\Global\ImageService;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\Validation\WarehouseAcl;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use App\WxUser;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Milon\Barcode\Facades\DNS1DFacade;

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
        $exportExcel = $request->input('exportExcel', false);
        $state = $request->input('state');
        $userId = $request->input('userId', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        [$resourcesQuery, $timeRanges] = $this->dealCommonQueries($request);

        if ($state) {
            switch ($state) {
                case InboundOrder::SHOW_STATE_DELETED: // 已删除
                    $resourcesQuery = $resourcesQuery->withTrashed()->whereNotNull('deleted_at');
                    break;
                case InboundOrder::SHOW_STATE_STOCKING: // 已清点
                    $resourcesQuery = $resourcesQuery->whereIn('state', InboundOrder::ofStockTakeState())
                        ->whereHas('stockTake', function ($query) {
                            $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
                        });
                    break;
                case 'user_shipping':
                    $resourcesQuery = $resourcesQuery->shipping(); // 2022-12-29 21:12 导出优化 这个状态分支是化吉之前加的在此改动保留的下来
                    break;
                default:
                    $resourcesQuery = $resourcesQuery->where('state', $state);
                    break;
            }
        }
        $resourcesQuery = $resourcesQuery->orderBy('created_at', 'desc');

        if ($exportExcel) {
            $ids = $request->input('ids', null);
            if (!empty($timeRanges['exportFrom']) && !empty($timeRanges['exportTo'])) {
                $resourcesQuery->whereBetween('created_at', [$timeRanges['exportFrom'], $timeRanges['exportTo']]);
            }
            if ($ids) {
                $resourcesQuery->whereIn('id', explode(',', $ids));
            }
            if ($request->input('getIds') === true) { // 获取 IDS 用于大批量产品导出
                return $resourcesQuery;
            } elseif ($request->input('getExportList') === true) { // 获取导出信息
                $entries = $resourcesQuery->with(['items.commodity', 'warehouse'])->get();
                $entries = InboundOrder::getFirstPutOnTimeBatch($entries);
                // @codingStandardsIgnoreLine
                return (new InboundOrderWriter($entries, '入库单导出'))->toDataArray();
            } else {
                $startTime = date('Y-m-d H:i:s', time());
                /** @var AdminUser $user */
                $user = Auth::guard('admin')->user();
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::query()->find($warehouseId);
                $exportName = InboundOrderExcelWriter::getExcelName($userId ?: $user->id, $warehouse->code);
                try {
                    $params = array_merge(
                        $request->all(),
                        [
                            'warehouseId' => $warehouseId,
                            'AdminUserId' => $user->id,
                        ]
                    );
                    $makeData = InboundOrderExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        $user,
                        [
                            'taskHash'    => $params,
                            'concurrency' => InboundOrderExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['exportName'] = $exportName;
                    $dataRedis['params'] = $params;
                    // 抛入异步服务处理excel导出
                    $res = (new AsyncTaskService())
                        ->redisLPush(InboundOrderExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res'      => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id'       => $makeData->getModelId()
                    ]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        InboundOrderExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        InboundOrderExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new \App\Exceptions\LogicException($e->getMessage());
                }
            }
        }
        $resources = $resourcesQuery->paginate(request('perPage', 20));

        //批量获取上架情况
        InboundOrder::getFirstPutOnTimeBatch($resources);
        foreach ($resources as $info) {
            if (!$info->put_on_at) {
                $info['put_on_at'] = '';
            }
        }

        return $this->response([
            'data' => $resources,
        ]);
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
        $warehouseEntry = $this->getResourceQuery()
            ->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity' => function ($query) {
                    $query->withoutGlobalScope(
                        \App\Scopes\DataAccessScope::class
                    );
                }
            ])
            ->where(['id' => $id])
            ->first();


        if ($warehouseEntry) {
            /**
             * 若是超大头程有上千个箱子，但实际对应产品不多，需要单独统计产品是否是首次入库
             * 否则按箱子->产品的顺序遍历，会因数据量过大而超时
            */
            $commodityItems = $warehouseEntry->items()->get()->unique('commodity_id');
            $isFirstEntryMap = [];
            foreach ($commodityItems as $item) {
                $isFirstEntryMap[$item->commodity_id] = $item->getSingletonIsFirstEntry();
            }
            $warehouseEntry->boxes->each(function ($box) use ($isFirstEntryMap) {
                $box->items->each(function ($item) use ($isFirstEntryMap) {
                    $item->setAppends([
                        'declareEnglishName',
                        'declareChineseName',
                        'SKU',
                        'declareValue',
                        'weight',
                        'barCode',
                    ]);
                    // 单独统计商品是否是首次入库
                    $item['isFirstEntry'] = $isFirstEntryMap[$item->commodity_id] ?? true;

                    // 追溯合并前的 SKU
                    $item->commodity->old_barCode = $item->commodity->platformBarCodes;
                    $item->commodity->old_SKU = $item->commodity->platformSKUs;
//                    if (!empty($plan = $item->commodity->commodityPlan)) {
//                        $item->commodity->old_barCode = $plan->from_barCode;
//                        $item->commodity->old_SKU = $plan->from_SKU;
//                        unset($plan, $item->commodity->commodityPlan);
//                    }
                });
            });
        }
        if (\request()->input('exportExcel') === 'true') {
            $startTime = date('Y-m-d H:i:s', time());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseEntry->warehouse_id);
            $warehouseEntry->warehouse = $warehouse;
            $user = Auth::guard('admin')->user();
            $exportName = InboundOrderHostShowExcelWriter::getExcelName($warehouseEntry->user_id, $warehouse->code);
            $dataRedis['list'] = (new InboundOrderShowWriter($warehouseEntry, $exportName))->toDataArray();
            try {
                $makeData = InboundOrderHostShowExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [$warehouseEntry->id],
                        'concurrency' => InboundOrderHostShowExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                $res = (new AsyncTaskService())
                    ->redisLPush(InboundOrderHostShowExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    InboundOrderHostShowExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    InboundOrderHostShowExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new LogicException($e->getMessage());
            }
        }

        return $this->response($warehouseEntry);
    }

    public function showOneBox($id, $boxId)
    {
        $warehouseEntry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        $oneBox = [];
        foreach ($warehouseEntry->boxes as $box) {
            if ($box->boxId == $boxId) {
                $box->items->each(function ($item) {
                    $item->setAppends([
                        'declareEnglishName',
                        'declareChineseName',
                        'SKU',
                        'declareValue',
                        'weight',
                        'barCode',
                        'isFirstEntry',
                    ]);
                });
                array_push($oneBox, $box);
                break;
            }
        }

        $ret = $warehouseEntry->toArray();
        $ret["boxes"] = $oneBox;

        return $this->response($ret);
    }

    /**
     * @throws LogicException
     */
    public function search(SearchRequest $request)
    {
        $entryId = $request->input('id');

        $entry = null;
        $boxId = null;

        //entryId 传入值可能为 entyId 或者 entryId.boxId
        $entryIdBoxId = explode(".", $entryId);
        if (count($entryIdBoxId) != 1) {
            //表明传入值是entryId.boxIndexId
            $entryId = $entryIdBoxId[0];
            $boxId = $entryIdBoxId[1];
            $entry = $this->getResourceQuery()->where('entryId', $entryId)->first();
        } else {
            $entry = $this->getResourceQuery()->where('entryId', $entryId)->first();
        }

        if (is_null($entry)) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.not-found'));
        }

        // 检查订单所在仓库与当前登录仓库是否一致
        WarehouseAcl::validateOrderWarehouseOwnership($entry->warehouse_id);

        if (!$entry->canPutAway()) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.cannot-putaway', [
                'state' => $entry->state
            ]));
        }

        // 顺丰判断逻辑-顺丰单如果是已关单状态-不允许上架 - 2025-10-17 会议确定
        /** @var InboundOrder $entry */
        if ($entry->isSfOrder() && $entry->sfInboundOrder->isClosed()) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.search.cannot-putaway-sf-closed'));
        }

        // 这里进行一个判断，如果是快递相关头程， 则必须填写箱子号
//        if ($entry->entry_type == InboundOrder::TYPE_EXPRESS) {
//            if (is_null($boxId)) {
//                throw new LogicException('快递类型头程上架时必须填写箱子号');
//            }
//
//            $box = $entry->boxes->where('boxId', $boxId)->first();
//            if (!$box) {
//                throw new LogicException('没有查找到对应箱子');
//            }
//            if (
//                !in_array(
//                    $box->state,
//                    [
//                        InboundOrderBox::STATE_RECEIVED,
//                        InboundOrderBox::STATE_STOCKTAKE,
//                        InboundOrderBox::STATE_CHECKED,
//                    ]
//                )
//            ) {
//                throw new LogicException('对应箱子还未进行入库单签收，不能清点上架');
//            }
//        }

        if (is_null($boxId)) {
            return $this->show($entry->id, new ShowRequest());
        } else {
            return $this->showOneBox($entry->id, $boxId);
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
        $warehouseEntry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items',
                'boxes.items.commodity'
            ])
            ->find($id);
        if (!$warehouseEntry) {
            throw new LogicException(Helper::trans('admin-warehouse-entries.print.deleted'));
        }
        $warehouseEntry->entryId_dns1d = DNS1DFacade::getBarcodePNG("{$warehouseEntry->entryId}", "C128B", 1, 50);
        $warehouseEntry->boxes->each(function ($box) {
            $box->items->each(function ($item) {
                $item->imageUrl = ImageService::square($item->commodity->image);
                $item->SKU = $item->getSKUAttribute();
            });
        });

        return $this->response(['warehouseEntry' => $warehouseEntry]);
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
        $warehouseEntry = $request->input('inboundOrder');
        if ($warehouseEntry->isPlatformOrder()) {
            throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
        }
        $warehouseEntry->delete();

        return $this->response();
    }

    /**
     * @throws LogicException
     */
    public function changeState(ChangeStateRequest $request)
    {
        $questionRemark = $request->input('questionRemark');
        $trackingNumber = $request->input('trackingNumber');
        $commercialInvoiceUrl = $request->input('commercialInvoiceUrl');
        $packingListUrl = $request->input('packingListUrl');
        $customsFileUrl = $request->input('customsFileUrl');

        $warehouseEntry = $request->input('inboundOrder');
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'approved') {
            $warehouseEntry->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.approved');
        }

        if ($eventName == 'approve_failed') {
            if ($warehouseEntry->isPlatformOrder()) {
                throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
            }
            $warehouseEntry->questionRemark = $questionRemark;
            $warehouseEntry->trackingNumber = $trackingNumber;
            $warehouseEntry->commercial_invoice_url = $commercialInvoiceUrl;
            $warehouseEntry->packing_list_url = $packingListUrl;
            $warehouseEntry->customs_file_url = $customsFileUrl;
            $warehouseEntry->save();

            $warehouseEntry->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.approve-failed');
        }

        if ($eventName == 'reserved') {
            $warehouseEntry->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.reserved');
        }

        if ($eventName == 'cancel_reserved') {
            $warehouseEntry->runEvent($eventName);
            $message = Helper::trans('admin-warehouse-entries.change-state.cancel-reserved');
        }

        return $this->response([], $message);
    }

    // 大宗入库单详情，询问张亮后，会给下面那个 entryDetail 两者合二为一
    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], Helper::trans('admin-warehouse-entries.count-detail.not-found'), 400);
        }

        if ($warehouseEntry->is_transport) {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }

        // 非转运产品整合显示，现在没有箱子的概念了，都是选择产品清点上架的
        $data = [];

        if (isset($warehouseEntry->items)) {
            $items = $warehouseEntry->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] =
                        $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] =
                        $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';
                    $row['commodity'] = [
                        'barCode' => $item->barCode,
                        'SKU' => $item->SKU,
                        'declareChineseName' => $item->declareChineseName,
                        'declareEnglishName' => $item->declareEnglishName,
                    ];

                    // 获取上架情况
                    $info = WarehouseStorageBoxCommodity::query()
                        ->where("warehouse_id", $warehouseEntry->warehouse_id ?? 0)
                        ->where("user_id", $warehouseEntry->user_id ?? 0)
                        ->where("commodity_id", $item->commodity_id)
                        ->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }

                    $data[$item->barCode] = $row;
                }
            }
        }
        return $this->response(array_values($data));
    }

    // 小包入库单详情
    public function entryDetail($id, EntryDetailRequest $request)
    {
        /** @var InboundOrder $res */
        $res = InboundOrder::find($id);
        $data = [];

        if (isset($res->items)) {
            $items = $res->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] = $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] = $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $item->barCode;
                    $row['SKU'] = $item->SKU;
                    $row['declareChineseName'] = $item->declareChineseName;
                    $row['declareEnglishName'] = $item->declareEnglishName;
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';

                    // 获取上架情况
                    $info = WarehouseStorageBoxCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user_id)
                        ->where("commodity_id", $item->commodity_id)->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }


                    $data[$item->barCode] = $row;
                }
            }
        }


        return $this->response($data);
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
