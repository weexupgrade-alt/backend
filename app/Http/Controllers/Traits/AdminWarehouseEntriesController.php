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
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\External\WeChatService;
use App\Services\Global\ImageService;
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
        $queryDateRange = $request->input('queryDateRange');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        // 精准查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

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
            // 根据入库单号查找，属于精确查找，不用限制时间了
            $removeTime = true;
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
            // 根据跟踪号查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        // 批量SKU/条码
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCodes = array_filter(array_map('trim', explode(',', $multiSkuOrBarCode)));

            if (!empty($multiSkuOrBarCodes)) {
                $removeTime = true;
                $commodityIds = Commodity::query()
                    ->where(function ($query) use ($multiSkuOrBarCodes) {
                        $query->whereIn('SKU', $multiSkuOrBarCodes)
                            ->orWhereIn('barCode', $multiSkuOrBarCodes);
                    })
                    ->pluck('id');
                if ($commodityIds->isEmpty()) {
                    // 如果传了值，但数据库中没查到匹配的 SKU/barCode，则返回空结果
                    return $resourcesQuery->whereRaw('1 = 0');
                }
                $resourcesQuery->whereHas('boxes.items', function ($query) use ($commodityIds) {
                    $query->whereIn('commodity_id', $commodityIds);
                });
            }
        }

        if (isset($userId)) {
            $resourcesQuery->where('user_id', $userId);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('warehouse-entries.index.time-range-exceeded'));
            }
        }

        // 如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $resourcesQuery->whereBetween('created_at', [$fromDate, $toDate]);
        }

        return $resourcesQuery;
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
        $resourcesQuery = $this->dealCommonQueries($request);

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

        foreach ($resources as $info) {
            $wrehouseEntry = new InboundOrder();
            // 获取上架情况
            $info['put_on_at'] = '';

            $putOnAt = $wrehouseEntry->getFirstPutOnTime($info->id);
            if ($putOnAt) {
                $info['put_on_at'] = $putOnAt;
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
        $query = $this->dealCommonQueries($request);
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
        $warehouseEntry = $request->input('inboundOrder');
        $data = $request->input('data');

        $warehouseEntry->update($data);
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
        /** @var InboundOrder $entry */
        $entry = $request->input('entry');
        $nowQueryTime = $request->input('nowQueryTime');
        // 拿取头程单的清点数据
        $stocktakes = InboundOrderStocktake::query()
            ->whereIn('source', [
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
                InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
            ])
            ->where('source_id', $entry->id)
            ->where('status', '<>', InboundOrderStocktake::STATUS_FINISHED)
            ->where('created_at', '<=', date('Y-m-d H:i:s', $nowQueryTime))
            ->get();

        if (count($stocktakes) == 0) {  /** @phpstan-ignore-line */
            throw new LogicException(
                Helper::trans(
                    'warehouse.no_stocktake_data_found',
                    [
                        'entryId' => $entry->entryId
                    ]
                )
            );
        }

        // 返回数据
        $res = null;

        // 上架数据
        $shelvesData = $request->input('shelves_data', null);

        // 上架的产品批量拿取一下
        $commodityList = Commodity::query()
            ->whereIn('id', array_column($shelvesData, 'commodity_id'))
            ->get()
            ->keyBy('id');
        // 实例化工具类
        $storageManager = new StorageManager();

        try {
            // 做一个事务
            DB::transaction(function () use (
                &$res,
                $entry,
                $shelvesData,
                $commodityList,
                $stocktakes,
                $storageManager
            ) {
                // 在上架之前，要拆分这些上架数据，因为可能需要上架同一储位的10个产品是不同清点里面的，
                // 找到每个上架产品对应的清点，以及整理好对应的上架数量。
                foreach ($shelvesData as $shelve) {
                    // 准备上架数量
                    $count = $shelve['count'];
                    while ($count > 0) {
                        /** @var Commodity $commodity */
                        $commodity = $commodityList[$shelve['commodity_id']];
                        $stocktakeItems = collect();
                        // 筛选一下清点详情，找到对应的产品，以及产品的上架数量
                        $stocktakes->each(function ($stocktake) use ($commodity, &$stocktakeItems) {
                            $stocktake->items()->get()->filter(function ($item) use ($commodity) {
                                // 过滤一下， 找到对应产品，并且已经上架数量小于清点数量
                                return $item->commodity_id == $commodity->id && $item->put_item_count < $item->count;
                            })->each(function ($item) use (&$stocktakeItems) {
                                $stocktakeItems->push($item);
                            });
                        });
                        // 拿取所有清点详情的可上架数量，比对下是否能够上架
                        $stocktakeItemSumCommodityCount = $stocktakeItems->sum(function ($item) {
                            return $item->count - $item->put_item_count;
                        });

                        // 记录一些日志
                        // @codingStandardsIgnoreStart
                        Helper::writeLog('temp', 'pda上架 头程编号：' . $entry->entryId . ' | ' . $entry->id);
                        Helper::writeLog('temp', 'pda上架 清点数据：' . json_encode($stocktakes->toArray()));
                        $log = 'pda上架' . ' $stocktakeItemSumCommodityCount:' . $stocktakeItemSumCommodityCount;
                        $log .= '；清点详情' . json_encode($stocktakeItems->toArray());
                        // @codingStandardsIgnoreEnd
                        Helper::writeLog('temp', $log);

                        // 不太对，如果当前的清点详情不足以支撑上架的话，应该再去看下有没有新的清点详情可用了，如果所有清点详情都不足，那就要报错了。
                        if ($stocktakeItemSumCommodityCount < $count) {
                            throw new LogicException(
                                Helper::trans('warehouse.no_count_stocktake_count', [
                                    'barCode' => $commodity->barCode,
                                ])
                            );
                        }
                        $stocktakeItem = $stocktakeItems->first();
                        if (empty($stocktakeItem)) {
                            throw new LogicException(
                                Helper::trans('warehouse.no_enough_stocktake_count', [
                                    'barCode' => $commodity->barCode,
                                ])
                            );
                        }
                        // 当前清点单可以上架的数量。
                        $canCount = $stocktakeItem->count - $stocktakeItem->put_item_count;
                        $canCount = min($canCount, $count);
                        // 整理上架数据，开始去上架
                        $tempData = $shelve;
                        $tempData['count'] = $canCount;
                        $tempData['stocktake_item_id'] = $stocktakeItem->id;
                        $tempShelvesData = [
                            $tempData
                        ];

                        // 执行上架操作之前，锁定准备上架的这批储位
                        $storageNumberList = $storageManager->getPutAwayContainerAndArea($tempShelvesData);
                        // 查看 是否有其他管理员正在执行上架操作
                        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

                        try {
                            // 进行尝试占用的判断，查看这批上架是否符合规范
                            WarehouseStorage::tryHoldJudge($tempShelvesData, $entry->warehouse_id, false);
                            // 储位排他锁
                            $storageManager->exclusiveBatchStorageLock(
                                StorageManager::SOURCE_TYPE_PUTAWAY,
                                $entry->id,
                                InboundOrder::class,
                                \auth()->id(),
                                $entry->warehouse_id,
                                $tempShelvesData,
                                false,
                            );
                            $res = $entry->runCharge([$tempShelvesData, $stocktakeItem->stocktake_id, false]);

                            // 解除储位锁定
                            $storageManager->batchStorageDeleteLock(
                                $storageNumberList,
                                $entry->warehouse_id,
                                StorageManager::SOURCE_TYPE_PUTAWAY
                            );
                        } catch (\Throwable $e) {
                            // 这里主要释放锁
                            // 解除储位锁定
                            $storageManager->batchStorageDeleteLock(
                                $storageNumberList,
                                $entry->warehouse_id,
                                StorageManager::SOURCE_TYPE_PUTAWAY
                            );
                            // 抛出异常到外层，记录异常。
                            throw $e;
                        }
                        $count -= $canCount;
                    }
                }
            });
        } catch (\Throwable $e) {
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog(
                    'warehouse_3_0_error_info',
                    // @codingStandardsIgnoreLine
                    json_encode(['PDA小包头程上架异常', $e->getMessage(), $e->getTraceAsString()])
                );
            }
            throw $e;
        }
        return $this->response($res);
    }

    // 上架接口
    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $res = null;

        /** @var InboundOrder $entry */
        $entry = $this->findResourceById($id);

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        /** @var bool|null $isTransport */
        $isTransport = $entry->is_transport ?? null;
        /**
         * 货柜规格，和是否有当前卸柜费的判断和存储移到了清点环节进行
         */
        // 验证上架数据
        Validator::make(
            $request->all(),
            $isTransport ? StorageManager::validateTransportShelvesArray() : array_merge(
                StorageManager::validateShelvesArray(),
                // 新增关于 stocktake_item_id 的验证，此验证只针对小包头程上架
                [
                    'shelves_data.*.stocktake_item_id' => [
                        'required',
                        'min:1',
                        new SnowflakeId(Helper::trans('admin-warehouse-entries.snowflake-id.stocktake-detail')),
                    ]
                ]
            ),
            array_merge(
                StorageManager::validateShelvesErrorMessageArray(),
                ($isTransport ?
                    [
                        'shelves_data.*.box_id.required' => Helper::trans('admin-warehouse-entries.do-put-away.transport-box-required'),
                    ] :
                    [
                        'shelves_data.*.stocktake_item_id.required' => Helper::trans('admin-warehouse-entries.do-put-away.stocktake-item-required'),
                    ])
            )
        )->validate();

        // 上架数据
        $shelvesData = $request->input('shelves_data', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], Helper::trans('admin-warehouse-entries.do-put-away.data-error'), 400);
        }
        // 上架对应清点单id
        $stockTakeId = $request->input('stocktake_id', null);
        if (empty($stockTakeId)) {
            return $this->response([], Helper::trans('admin-warehouse-entries.do-put-away.stocktake-missing'), 400);
        }

        if (!$entry) {  /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('admin-warehouse-entries.count-detail.not-found'), 404);
        }

        // 在这里进行一个判断，
        // 如果是快递类型的头程上架，那么上架数量，+ 已上架数量，
        // 是否超过了 箱子预处理的最大数量
//        if ($entry->entry_type == InboundOrder::TYPE_EXPRESS && !$entry->is_transport) {
//            // 查看本次上架的箱子，有哪些是已经上架过的，上架过的，不允许在此上架
//            // 拿取本次上架的所有清点单详情id
//            $stocktakeItems = collect($shelvesData)->pluck('stocktake_item_id')->unique()->toArray();
//            // 拿取所有清点详情内的箱子id
//            $stocktakeItemBoxIds = InboundOrderStocktakeItem::query()
//                ->whereIn('id', $stocktakeItems)
//                ->get()
//                ->flatMap(fn($item) => explode(',', $item->box_id))
//                ->unique()
//                ->filter()
//                ->values()
//                ->toArray();
//            $entry->boxes()
//                ->whereIn('boxId', $stocktakeItemBoxIds)
//                ->get()
//                ->each(function (InboundOrderBox $box) {
//                    if ($box->state == InboundOrderBox::STATE_CHECKED) {
//                        throw new LogicException('箱子 ' . $box->boxId . ' 已经上架过，不能再次上架');
//                    }
//                });
//            $totalPutCount = $entry->item_real_count;
//            $needPutCount = collect($shelvesData)->sum('count');
//            // 预处理数量
//            $receivedCount = $entry->calGetReceivedCount();
//            if ($needPutCount + $totalPutCount > $receivedCount) {
//                throw new LogicException('本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量');
//            }
//        }

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $entry->is_truck ?? null;
        $arrivedTruckCount = $entry->arrived_truck_count ?? null;

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree(
            $stockTakeId,
            $shelvesData,
            $isTransport,
            $isTruck,
            $arrivedTruckCount
        );

        /**
         * 货柜规格相关的判断与录入放到了清点环节
         */

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
//        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

        try {
            DB::transaction(function () use (
                &$res,
                $storageManager,
                $storageNumberList,
                $entry,
                $shelvesData,
                $stockTakeId,
                $isTransport
            ) {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $entry->warehouse_id, $isTransport);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_PUTAWAY,
                    $entry->id,
                    InboundOrder::class,
                    \auth()->id(),
                    $entry->warehouse_id,
                    $shelvesData,
                    $isTransport,
                );
                $res = $entry->runCharge([$shelvesData, $stockTakeId, $isTransport]);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $entry->warehouse_id,
                    StorageManager::SOURCE_TYPE_PUTAWAY
                );
            });
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $storageNumberList,
                $entry->warehouse_id,
                StorageManager::SOURCE_TYPE_PUTAWAY
            );
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog(
                    'warehouse_3_0_error_info',
                    // @codingStandardsIgnoreLine
                    json_encode(['小包头程上架异常', $e->getMessage(), $e->getTraceAsString()])
                );
            }
            throw $e;
        }

        try {
            $wxUser = WxUser::where('user_id', $entry->user_id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();

                $params = [
                    // @codingStandardsIgnoreLine
                    'first' => ['value' => '头程：' . $entry->entryId . '已上架'],
                    'keyword1' => ['value' => Carbon::now()->toDateTimeString()],
                    'keyword2' => ['value' => $entry->warehouse->getAddress()],
                ];
                $templateId = config('weixin.template.warehousing_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', 'Common:' . $exception->getMessage());
        }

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
