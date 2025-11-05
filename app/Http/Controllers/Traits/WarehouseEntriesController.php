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
use App\Imports\InboundOrderBoxes;
use App\Imports\ScatterImport;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\OrderAddress;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\ClientInboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\InboundOrderShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderShowWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Services\Global\ImageService;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        $datetime = now()->format('Y-m-d H:i:s');
        $address = OrderAddress::warehouseAddress(Auth::user(), $warehouseEntry->warehouse_id);

        $warehouseEntry->boxes->each(function ($box) use ($warehouseEntry) {
            $box->box_dns1d = DNS1DFacade::getBarcodePNG("{$warehouseEntry->entryId}.{$box->boxId}", "C128B", 1, 50);
            $box->items->each(fn($item) => $item->imageUrl = ImageService::square($item->commodity->image));
        });

        return $this->response(['warehouse_entry' => $warehouseEntry, 'datetime' => $datetime, 'address' => $address]);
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
            ->where('user_id', Auth::user()->id);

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

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $resourcesQuery->whereBetween('created_at', [$from, $to]);
        }
        return $resourcesQuery;
    }

    public function index(IndexRequest $request)
    {
        $exportExcel = $request->input('exportExcel', false);
        $state = $request->input('state');
        $resourcesQuery = $this->dealCommonQueries($request)->with('items');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $countQuery = clone $resourcesQuery;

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
                case InboundOrder::STATE_SHIPPING:
                    // 如果是运输中， 那么要排除清单中的数据
                    $resourcesQuery = $resourcesQuery->where('state', InboundOrder::STATE_SHIPPING)
                        ->whereDoesntHave('stockTake');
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
                $entries = $resourcesQuery->get();
                $entries = InboundOrder::getFirstPutOnTimeBatch($entries);
                // @codingStandardsIgnoreLine
                return (new InboundOrderWriter($entries, '入库单导出'))->toDataArray();
            } else {
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::query()->find($warehouseId);
                $startTime = date('Y-m-d H:i:s', time());
                $user = Auth::user();
                $exportName = ClientInboundOrderExcelWriter::getExcelName($user->id, $warehouse->code);
                $params = [
                    'UserId' => $user->id,
                    'warehouseId' => $warehouseId,
                ];
                $params = array_merge($params, $request->all());
                try {
                    $makeData = ClientInboundOrderExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        $user,
                        [
                            'taskHash'    => $params,
                            'concurrency' => ClientInboundOrderExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['exportName'] = $exportName;
                    $dataRedis['params'] = $params;
                    $res = (new AsyncTaskService())
                        ->redisLPush(ClientInboundOrderExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res'      => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id'       => $makeData->getModelId()
                    ]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        ClientInboundOrderExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        ClientInboundOrderExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new LogicException($e->getMessage());
                }
            }
        }
        $resources = $resourcesQuery->paginate(request('perPage', 20));

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', InboundOrder::STATE_DRAFT)->count();
        $shippingCountQuery = clone $countQuery;
        $userShippingCount = $shippingCountQuery->whereIn('state', InboundOrder::userShippingState())->count();
        $onShelvesCountQuery = clone $countQuery;
        $onShelvesCount = $onShelvesCountQuery->where('state', InboundOrder::STATE_ON_SHELVES)->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();
        $stockingCountQuery = clone $countQuery;
        $stockingCount = $stockingCountQuery->whereIn('state', InboundOrder::ofStockTakeState())
            ->whereHas('stockTake', function ($query) {
                $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
            })->count();

        foreach ($resources as $info) {
            $wrehouseEntry = new InboundOrder();
            // 获取上架情况
            $info['put_on_at'] = '';

            $putOnAt = $wrehouseEntry->getFirstPutOnTime($info->id);
            if ($putOnAt) {
                $info['put_on_at'] = $putOnAt;
            }
        }

        return $this->response(['data' => $resources, 'meta' => compact('draftCount', 'userShippingCount', 'onShelvesCount', 'deletedCount', 'stockingCount')]);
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
            $entry = $request->input('inboundOrder');
            $message = null;
            $eventName = $request->input('event');

            if ($eventName == 'confirm' || $eventName == 'confirm_shipping') {
                if ($entry->is_official_shipper && (!$entry->commercial_invoice_url || !$entry->packing_list_url || !$entry->customs_file_url)) {
                    throw new LogicException(Helper::trans('warehouse-entries.change-state.missing-documents'));
                }

                $entry->runEvent($eventName);
                $message = Helper::trans('warehouse-entries.change-state.confirm-success');
            }

            return $this->response([], $message);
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
        $reader = new InboundOrderReader();
        try {
            $response = $reader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $message]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            Helper::writeLog('async_excel_reader_log', $message);
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $message]));
        }
    }

    public function store(StoreRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            $warehouseEntryModelName = $this->getResourceModelName();

            $data['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($data);
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录item 总数
            $itemCount = 0;
            $boxId = 0;
            foreach ($data['boxes'] as $value) {
                for ($i = 0; $i < $value['count']; $i++) {
                    $boxId += 1;
                    $box = new $warehouseEntryBoxModelName(['boxId' => $boxId]);
                    $box->entry_id = $warehouseEntry->id;
                    $box->save();
                    foreach ($value['items'] as $item) {
                        $boxItem = new $warehouseEntryBoxItemModelName([
                            'commodity_id' => $item['id'],
                            'count' => $item['count']
                        ]);
                        $itemCount += $item['count'];
                        $box->items()->save($boxItem);
                    }
                    $warehouseEntry->boxes()->save($box);
                }
            }
            // 保存 item 总数
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return $this->response();
    }

    public function update(UpdateRequest $request)
    {
        $warehouseEntry = $request->input('inboundOrder');

        $data = $request->validated();

        DB::transaction(function () use ($warehouseEntry, $data) {
            $warehouseEntry->update($data);
            $warehouseEntry->items()->each(function ($item) {
                $item->delete();
            });
            $warehouseEntry->boxes()->each(function ($box) {
                $box->delete();
            });

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录 item 总数
            $itemCount = 0;
            $boxId = 0;
            foreach ($data['boxes'] as $value) {
                for ($i = 0; $i < $value['count']; $i++) {
                    $boxId += 1;
                    $box = new $warehouseEntryBoxModelName(['boxId' => $boxId]);
                    $box->entry_id = $warehouseEntry->id;
                    $box->save();

                    foreach ($value['items'] as $item) {
                        $boxItem = new $warehouseEntryBoxItemModelName([
                            'commodity_id' => $item['id'],
                            'count' => $item['count']
                        ]);
                        $itemCount += $item['count'];
                        $box->items()->save($boxItem);
                    }
                    $warehouseEntry->boxes()->save($box);
                }
            }
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return $this->response();
    }

    // 已预约前修改
    public function updateBeforeShipping(UpdateBeforeShippingRequest $request)
    {
        $warehouseEntry = $request->input('inboundOrder');

        $trackingNumber = $request->input('trackingNumber');
        $remark = $request->input('remark');
        $boxes = $request->input('boxes');

        $data = [];

        if ($trackingNumber) {
            $data['trackingNumber'] = $trackingNumber;
        }

        if ($boxes) {
            $data['boxes'] = $boxes;
        }

        if ($remark) {
            $data['remark'] = $remark;
        }

        DB::transaction(function () use ($warehouseEntry, $data) {
            // 拿取头程现在的状态， 来决定新创建箱子的状态
            $boxState = $warehouseEntry->state == InboundOrder::STATE_DRAFT ?
                InboundOrderBox::STATE_DRAFT :
                InboundOrderBox::STATE_WAIT;

            $warehouseEntry->update($data);

            if (array_key_exists('boxes', $data)) {
                $warehouseEntry->items()->each(function ($item) {
                    $item->delete();
                });
                $warehouseEntry->boxes()->each(function ($box) {
                    $box->delete();
                });

                $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
                $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

                // 记录商品总数
                $itemCount = 0;
                $boxId = 0;
                foreach ($data['boxes'] as $value) {
                    for ($i = 0; $i < $value['count']; $i++) {
                        $boxId += 1;
                        $box = new $warehouseEntryBoxModelName(['boxId' => $boxId]);
                        $box->entry_id = $warehouseEntry->id;
                        $box->save();
                        // 根据头程单的状态，来确认重新创建的箱的状态
                        $box->state = $boxState;
                        $box->save();

                        foreach ($value['items'] as $item) {
                            $boxItem = new $warehouseEntryBoxItemModelName([
                                'commodity_id' => $item['id'],
                                'count' => $item['count']
                            ]);
                            $itemCount += $item['count'];
                            $box->items()->save($boxItem);
                        }

                        $warehouseEntry->boxes()->save($box);
                    }
                }
                $warehouseEntry->item_count = $itemCount;
                $warehouseEntry->save();
            }
        });

        return $this->response();
    }

    public function show($id, ShowRequest $request)
    {
        $model = $this->getResourceModel();
        $warehouseEntry = $model->query()->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->doesntHave('order');
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        if ($warehouseEntry) {
            $warehouseEntry->boxes->each(function ($box) {
                $box->items->each->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
            });
        }
        if (\request()->input('exportExcel') === 'true') {
            $startTime = date('Y-m-d H:i:s', time());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseEntry->warehouse_id);
            $warehouseEntry->warehouse = $warehouse;
            $user = Auth::user();
            $exportName = InboundOrderShowExcelWriter::getExcelName($user->id, $warehouse->code);
            $dataRedis['list'] = (new InboundOrderShowWriter($warehouseEntry, $exportName))->toDataArray();
            try {
                $makeData = InboundOrderShowExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [$id],
                        'concurrency' => InboundOrderShowExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                $res = (new AsyncTaskService())
                    ->redisLPush(InboundOrderShowExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    InboundOrderShowExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    InboundOrderShowExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new LogicException($e->getMessage());
            }
        }
        return $this->response($warehouseEntry);
    }

    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], Helper::trans('warehouse-entries.count-detail.not-found'), 400);
        } else {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }
    }

    public function entryDetail($id)
    {
        /** @var InboundOrder $res */
        $res = InboundOrder::with('items')->find($id);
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
                    $info = WarehouseStorageBoxCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user->id)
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

    public function destroy($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);

        if ($warehouseEntry) {
            $warehouseEntry->delete();

            $warehouseEntryModelName = $this->getResourceModelName();
            if ($warehouseEntryModelName == 'App\ReturnPlanEntry') {
                $boxes = ReturnPlanEntryBox::where('entry_id', $id)->get();
                foreach ($boxes as $box) {
                    ReturnPlanEntryBoxItem::where('box_id', $box->id)->delete();
                    $box->delete();
                }
            }
        }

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
        if (!$request->hasFile('file')) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }

        $sheets = Excel::toArray(new InboundOrderBoxes(), $request->file('file'));
        $data = $sheets[1]; // 第 0 个 sheet 是填写示例，第 1 个才是实际内容
        // 去掉第一行，因为第一行是表头
        array_shift($data);

        // $data 是一个数组，每个元素是一行数据的数组， 结构是这样的： 0 => 标识号； 1 => 箱数 ；2 => sku ; 3 => 单箱数量；
        // 增加校验： 1. sku 必须存在； 2.按照标识号合并，必须一致，且必须大于 0； 3. 同标识号下的 sku 不能重复

        $url = $this->validateBoxData($data);
        if ($url) {
            return $this->response([
                'success' => false,
                'errorFileUrl' => $url
            ], null, 422);
        }

        // 如果没有错误， 则按照 标识号进行分组， 返回分组后的数据
        $groupedData = $this->groupDataByIdentifier($data);

        return $this->response([
            'success' => true,
            'data' => $groupedData
        ]);
    }

    /**
     * 校验装箱单数据
     *
     * @param array $data Excel数据数组，每行格式：[0 => 标识号, 1 => 箱数, 2 => sku, 3 => 单箱数量]
     * @throws LogicException
     */
    protected function validateBoxData(array $data)
    {
        if (empty($data)) {
            throw new LogicException('File is empty or has no data rows.');
        }

        // 收集所有错误信息
        $errors = $this->collectValidationErrors($data);

        // 如果有错误，生成错误Excel并抛出异常
        if (!empty($errors)) {
            $errorFileUrl = $this->generateErrorExcel($errors, $data);
            return $errorFileUrl;
        }
        return null;
    }

    /**
     * 收集所有校验错误
     *
     * @param array $data Excel数据数组
     * @return array 错误信息数组
     */
    protected function collectValidationErrors(array $data): array
    {
        $errors = [];
        $groupedData = [];
        $allSkus = [];
        $rowData = []; // 存储每行的详细信息，用于后续校验

        // 第一遍：基础格式校验和数据收集
        foreach ($data as $index => $row) {
            $rowIndex = (int)$index + 2; // Excel行号（从2开始，因为第1行是表头）

            // 检查数据完整性
            if (count($row) < 4) {
                $errors[] = Helper::trans("inbound-order-box.import.data-incomplete", ["index" => $rowIndex]);
                continue;
            }

            $identifier = trim($row[0] ?? '');
            $boxCount = trim($row[1] ?? '');
            $sku = trim($row[2] ?? '');
            $quantityPerBox = trim($row[3] ?? '');

            // 检查必填字段
            if (empty($identifier)) {
                $errors[] = Helper::trans("inbound-order-box.import.identifier-not-null", ["index" => $rowIndex]);
                continue;
            }

            if (empty($boxCount) || !is_numeric($boxCount) || $boxCount <= 0) {
                $errors[] = Helper::trans("inbound-order-box.import.box_count_bigger_zero", ["index" => $rowIndex]);
                continue;
            }

            if (empty($sku)) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-not-null", ["index" => $rowIndex]);
                continue;
            }

            if (empty($quantityPerBox) || !is_numeric($quantityPerBox) || $quantityPerBox <= 0) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-count_bigger_zero", ["index" => $rowIndex]);
                continue;
            }

            // 按标识号分组，并检查箱数是否一致
            if (!isset($groupedData[$identifier])) {
                $groupedData[$identifier] = [
                    'box_count' => $boxCount,
                    'box_count_rows' => [$rowIndex], // 记录该箱数对应的行号
                    'skus' => [],
                    'rows' => [],
                    'sku_rows' => [] // 记录每个SKU对应的行号
                ];
            } else {
                // 检查同标识号下箱数是否一致
                if ($groupedData[$identifier]['box_count'] != $boxCount) {
                    $previousRows = implode('、', $groupedData[$identifier]['box_count_rows']);
                    $errors[] = Helper::trans("inbound-order-box.import.box-count-must-equal", [
                        "index" => $rowIndex,
                        'boxCount' => $boxCount,
                        'identifier' => $identifier,
                        'previousRows' => $previousRows,
                        'previousRowsCount' => $groupedData[$identifier]['box_count']
                    ]);
                } else {
                    // 箱数一致，添加行号到记录中
                    $groupedData[$identifier]['box_count_rows'][] = $rowIndex;
                }
            }

            // 检查同标识号下SKU是否重复
            if (in_array($sku, $groupedData[$identifier]['skus'])) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-repeated", [
                        "index" => $rowIndex,
                        "identifier" => $identifier,
                        'sku' => $sku,
                    ]);
                continue;
            }

            $groupedData[$identifier]['skus'][] = $sku;
            $groupedData[$identifier]['rows'][] = $rowIndex;
            $groupedData[$identifier]['sku_rows'][$sku] = $rowIndex;
            $allSkus[] = $sku;
            $rowData[$rowIndex] = [
                'identifier' => $identifier,
                'sku' => $sku,
                'box_count' => $boxCount,
                'row_index' => $rowIndex
            ];
        }

        // 第二遍：SKU存在性校验
        $skuErrors = $this->validateSkusExist($allSkus, $rowData);
        $errors = array_merge($errors, $skuErrors);

        return $errors;
    }

    /**
     * 校验SKU是否存在
     * @return array 错误信息数组
     */
    protected function validateSkusExist(array $skus, mixed $rowData): array
    {
        $errors = [];

        if (empty($skus)) {
            return $errors;
        }

        /** @psalm-suppress NoInterfaceProperties */
        $existingSkus = Commodity::query()
            ->where('user_id', Auth::user()->id)
            ->whereIn('SKU', $skus)
            ->pluck('SKU')
            ->toArray();

        $nonExistingSkus = array_diff($skus, $existingSkus);

        foreach ($nonExistingSkus as $sku) {
            // 找到该SKU对应的行号
            $rowIndex = null;
            foreach ($rowData as $row) {
                if ($row['sku'] === $sku) {
                    $rowIndex = $row['row_index'];
                    break;
                }
            }

            if ($rowIndex) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-not-exist", [
                        "index" => $rowIndex,
                        'sku' => $sku,
                    ]);
            }
        }

        return $errors;
    }

    /**
     * 生成错误Excel文件
     *
     * @param array $errors 错误信息数组
     * @param array $originalData 原始Excel数据
     * @return string|null OSS文件URL
     * @throws LogicException
     */
    // @codingStandardsIgnoreStart
    protected function generateErrorExcel(array $errors, array $originalData)
    {
        try {
            // 准备Excel数据 - 显示所有原始数据，并在错误行标记错误原因
            $excelData = [];
            $headerRow = app()->getLocale() == 'en_US' ?
                ["*Identifier","*Box Count",	"*SKU",	"*SKU Count"] : ['*标识号', '*箱数', '*SKU', '*单箱数量', '错误原因']; // 表头

            // 将错误信息按行号分组，方便后续查找
            $errorsByRow = [];
            foreach ($errors as $error) {
                if (preg_match('/(\d+)/', $error, $matches)) {
                    $excelRow = intval($matches[1]); // Excel行号（从1开始）
                    $errorsByRow[$excelRow] = $error;
                }
            }

            // 遍历所有原始数据行，为每行检查是否有错误
            foreach ($originalData as $index => $originalRow) {
                $excelRow = (int)$index + 2; // 转换为Excel行号（第1行是表头，数据从第2行开始）
                $errorMessage = $errorsByRow[$excelRow] ?? ''; // 获取该行的错误信息，如果没有则为空

                // 构建数据行，保留原始数据，第5列显示错误原因
                $row = [
                    $originalRow[0] ?? '', // 标识号
                    $originalRow[1] ?? '', // 箱数
                    $originalRow[2] ?? '', // SKU
                    $originalRow[3] ?? '', // 单箱数量
                    $errorMessage // 错误原因（如果没有错误则为空）
                ];

                $excelData[] = $row;
            }

            // 生成Excel文件
            $fileName = 'Inbound_Order_Box_Import_Error' . date('Y-m-d_H-i-s') . '.xlsx';

            $excel = new \Vtiful\Kernel\Excel(['path' => storage_path('app')]);
            $filePath = $excel->fileName($fileName)
                ->header($headerRow)
                ->data($excelData)
                ->output();

            // 上传到OSS
            $ossKey = 'excel_errors/' . date('Y/m/d') . '/' . $fileName;
            $ossUrl = Helper::uploadOss($filePath, $ossKey, 'excel');

            if (!$ossUrl) {
                throw new LogicException('Upload Error Excel Failed');
            }

            // 删除临时文件
            if (file_exists($filePath)) {
                unlink($filePath);
            }

            return Helper::ossUrl($ossUrl);
        } catch (\Exception $e) {
            Helper::writeLog('box_import_error', [
                'message' => '生成错误Excel文件失败',
                'error' => $e->getMessage(),
                'errors' => $errors
            ]);
            throw new LogicException('Failed to generate error report：' . $e->getMessage());
        }
    }
    // @codingStandardsIgnoreEnd


    /**
     * 获取指定行的原始数据
     *
     * @param int $rowIndex 行索引（0基）
     * @param array $originalData 原始Excel数据
     * @return array|null 原始数据行，如果找不到返回null
     */
    protected function getOriginalDataRow(int $rowIndex, array $originalData): ?array
    {
        if ($rowIndex >= 0 && $rowIndex < count($originalData)) {
            return $originalData[$rowIndex];
        }
        return null;
    }

    /**
     * 按标识号分组数据
     *
     * @param array $data Excel数据数组，每行格式：[0 => 标识号, 1 => 箱数, 2 => sku, 3 => 单箱数量]
     * @return array 按标识号分组的数据
     */
    protected function groupDataByIdentifier(array $data): array
    {
        $groupedData = [];

        foreach ($data as $row) {
            $identifier = trim($row[0] ?? '');
            $boxCount = (int) trim($row[1] ?? '');
            $sku = trim($row[2] ?? '');
            $count = (int) trim($row[3] ?? '');

            // 初始化标识号分组
            if (!isset($groupedData[$identifier])) {
                $groupedData[$identifier] = [
                    'identifier' => $identifier,
                    'box_count' => $boxCount,
                    'items' => []
                ];
            }

            // 添加商品明细
            $groupedData[$identifier]['items'][] = [
                'sku' => $sku,
                'count' => $count,
                'id' => Commodity::where('user_id', Auth::user()->id)->where('sku', $sku)->first()->id,
            ];
        }

        return array_values($groupedData); // 重新索引数组，返回索引数组
    }
}
