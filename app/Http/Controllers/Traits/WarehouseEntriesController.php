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
use App\Models\SfExpress\SfCommodity;
use App\OrderAddress;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\ClientInboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\InboundOrderShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderShowWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\ImageService;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Exception;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Support\Facades\Cache;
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

        // 精准查询移除时间限制
        $removeTime = false;

        // 用户在创建 转运订单时，会来查 符合条件的转运头程，这时候不能只看三个月的数据
        if ($filterZeroBoxEntry && $isTransport) {
            $removeTime = true;
        }

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $resourcesQuery = $this->getResourceQuery()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id)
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
            // 根据入库单号查找，属于精确查找，不用限制时间了
            $removeTime = true;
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
            // 根据跟踪号查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        // 批量SKU/条码
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCodes = array_filter(array_map('trim', explode(',', $multiSkuOrBarCode)));

            if (!empty($multiSkuOrBarCodes)) {
                $removeTime = true;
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
                    return $resourcesQuery->whereRaw('1 = 0');
                }
                $resourcesQuery->whereHas('boxes.items', function ($query) use ($commodityIds) {
                        $query->whereIn('commodity_id', $commodityIds);
                });
            }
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

        // 这里需要进行一个判断，箱子数量 * 箱子内不同产品数量 + 箱子数量 > 2000 的话，则进行一个报错，不允许创建
        $numberOfBoundaries = 0;
        foreach ($data['boxes'] as $value) {
            $boxCount = $value['count'];
            // 拿取箱子内不同产品数量
            $diffCommodityCount = collect($value['items'])->pluck('id')->unique()->count();
            $numberOfBoundaries += $boxCount * $diffCommodityCount + $boxCount;
        }

        if ($numberOfBoundaries > 2000) {
            throw new LogicException(Helper::trans('warehouse-entries.store.too-many-boxes'));
        }

        DB::transaction(function () use ($data) {
            $warehouseEntryModelName = $this->getResourceModelName();

            $data['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($data);
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 这里需要手动生成雪花id
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
            // 记录item 总数
            $itemCount = 0;
            $boxId = 0;
            foreach ($data['boxes'] as $value) {
                // 拿取箱子数量
                /** @var InboundOrderBox[] $boxTableData */
                $boxTableData = [];
                /** @var InboundOrderBoxItem[] $boxItemTableData */
                $boxItemTableData = [];
                // 批量生产箱子id
                for ($i = 0; $i < $value['count']; $i++) {
                    $boxId += 1;
                    $boxTableId = $snowflake->id();
                    $boxTableData[] = new $warehouseEntryBoxModelName([
                        'id' => $boxTableId,
                        'boxId' => $boxId,
                        'entry_id' => $warehouseEntry->id,
                    ]);

                    foreach ($value['items'] as $item) {
                        $itemCount += $item['count'];
                        $boxItemTableId = $snowflake->id();
                        $boxItemTableData[] = new $warehouseEntryBoxItemModelName([
                            'box_id' => $boxTableId,
                            'id' => $boxItemTableId,
                            'commodity_id' => $item['id'],
                            'count' => $item['count'],
                        ]);
                    }
                }

                // 批量插入箱子数据
                // 循环触发laravel事件
                foreach ($boxTableData as $model) {
                    $model->batchInsertBeforeEvent();
                }
                // 分批插入，每批100条数据
                collect($boxTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxModelName) {
                    $warehouseEntryBoxModelName::insert(
                        $chunk->map(function ($model) {
                            return array_merge($model->getAttributes(), [
                                'created_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);
                        })->all()
                    );
                });
                // 循环触发事件写入审计
                foreach ($boxTableData as $model) {
                    $model->batchInsertAfterEvent();
                }

                // 批量插入箱子物品数据
                // 循环触发laravel事件
                foreach ($boxItemTableData as $model) {
                    $model->batchInsertBeforeEvent();
                }
                // 分批插入，每批100条数据
                collect($boxItemTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxItemModelName) {
                    $warehouseEntryBoxItemModelName::insert(
                        $chunk->map(function ($model) {
                            return array_merge($model->getAttributes(), [
                                'created_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);
                        })->all()
                    );
                });
                // 循环触发事件写入审计
                foreach ($boxItemTableData as $model) {
                    $model->batchInsertAfterEvent();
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

        // 这里需要进行一个判断，箱子数量 * 箱子内不同产品数量 + 箱子数量 > 2000 的话，则进行一个报错，不允许创建
        $numberOfBoundaries = 0;
        foreach ($data['boxes'] as $value) {
            $boxCount = $value['count'];
            // 拿取箱子内不同产品数量
            $diffCommodityCount = collect($value['items'])->pluck('id')->unique()->count();
            $numberOfBoundaries += $boxCount * $diffCommodityCount + $boxCount;
        }

        if ($numberOfBoundaries > 2000) {
            throw new LogicException(Helper::trans('warehouse-entries.store.too-many-boxes'));
        }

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

            // 这里需要手动生成雪花id
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
            // 记录 item 总数
            $itemCount = 0;
            $boxId = 0;
            foreach ($data['boxes'] as $value) {
                // 拿取箱子数量
                /** @var InboundOrderBox[] $boxTableData */
                $boxTableData = [];
                /** @var InboundOrderBoxItem[] $boxItemTableData */
                $boxItemTableData = [];
                // 批量生产箱子id
                for ($i = 0; $i < $value['count']; $i++) {
                    $boxId += 1;
                    $boxTableId = $snowflake->id();
                    $boxTableData[] = new $warehouseEntryBoxModelName([
                        'id' => $boxTableId,
                        'boxId' => $boxId,
                        'entry_id' => $warehouseEntry->id,
                    ]);

                    foreach ($value['items'] as $item) {
                        $itemCount += $item['count'];
                        $boxItemTableId = $snowflake->id();
                        $boxItemTableData[] = new $warehouseEntryBoxItemModelName([
                            'box_id' => $boxTableId,
                            'id' => $boxItemTableId,
                            'commodity_id' => $item['id'],
                            'count' => $item['count'],
                        ]);
                    }
                }

                // 批量插入箱子数据
                // 循环触发laravel事件
                foreach ($boxTableData as $model) {
                    $model->batchInsertBeforeEvent();
                }
                collect($boxTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxModelName) {
                    $warehouseEntryBoxModelName::insert(
                        $chunk->map(function ($model) {
                            return array_merge($model->getAttributes(), [
                                'created_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);
                        })->all()
                    );
                });
                // 循环触发事件写入审计
                foreach ($boxTableData as $model) {
                    $model->batchInsertAfterEvent();
                }

                // 批量插入箱子物品数据
                // 循环触发laravel事件
                foreach ($boxItemTableData as $model) {
                    $model->batchInsertBeforeEvent();
                }
                collect($boxItemTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxItemModelName) {
                    $warehouseEntryBoxItemModelName::insert(
                        $chunk->map(function ($model) {
                            return array_merge($model->getAttributes(), [
                                'created_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);
                        })->all()
                    );
                });
                // 循环触发事件写入审计
                foreach ($boxItemTableData as $model) {
                    $model->batchInsertAfterEvent();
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
        if (
            $warehouseEntry->isPlatformOrder() &&
            in_array($warehouseEntry->state, [InboundOrder::STATE_DRAFT, InboundOrder::STATE_SHIPPING])
        ) {
            throw new LogicException(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
        }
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

        // 这里需要进行一个判断，箱子数量 * 箱子内不同产品数量 + 箱子数量 > 2000 的话，则进行一个报错，不允许创建
        $numberOfBoundaries = 0;
        foreach ($data['boxes'] as $value) {
            $boxCount = $value['count'];
            // 拿取箱子内不同产品数量
            $diffCommodityCount = collect($value['items'])->pluck('id')->unique()->count();
            $numberOfBoundaries += $boxCount * $diffCommodityCount + $boxCount;
        }

        if ($numberOfBoundaries > 2000) {
            throw new LogicException(Helper::trans('warehouse-entries.store.too-many-boxes'));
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

                // 这里需要手动生成雪花id
                $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                // 记录商品总数
                $itemCount = 0;
                $boxId = 0;
                foreach ($data['boxes'] as $value) {
                    // 拿取箱子数量
                    /** @var InboundOrderBox[] $boxTableData */
                    $boxTableData = [];
                    /** @var InboundOrderBoxItem[] $boxItemTableData */
                    $boxItemTableData = [];
                    // 批量生产箱子id
                    for ($i = 0; $i < $value['count']; $i++) {
                        $boxId += 1;
                        $boxTableId = $snowflake->id();
                        $boxTableData[] = new $warehouseEntryBoxModelName([
                            'id' => $boxTableId,
                            'boxId' => $boxId,
                            'entry_id' => $warehouseEntry->id,
                            'state' => $boxState,
                        ]);

                        foreach ($value['items'] as $item) {
                            $itemCount += $item['count'];
                            $boxItemTableId = $snowflake->id();
                            $boxItemTableData[] = new $warehouseEntryBoxItemModelName([
                                'box_id' => $boxTableId,
                                'id' => $boxItemTableId,
                                'commodity_id' => $item['id'],
                                'count' => $item['count'],
                            ]);
                        }
                    }

                    // 批量插入箱子数据
                    // 循环触发laravel事件
                    foreach ($boxTableData as $model) {
                        $model->batchInsertBeforeEvent();
                    }
                    collect($boxTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxModelName) {
                        $warehouseEntryBoxModelName::insert(
                            $chunk->map(function ($model) {
                                return array_merge($model->getAttributes(), [
                                    'created_at' => Carbon::now(),
                                    'updated_at' => Carbon::now(),
                                ]);
                            })->all()
                        );
                    });
                    // 循环触发事件写入审计
                    foreach ($boxTableData as $model) {
                        $model->batchInsertAfterEvent();
                    }

                    // 批量插入箱子物品数据
                    // 循环触发laravel事件
                    foreach ($boxItemTableData as $model) {
                        $model->batchInsertBeforeEvent();
                    }
                    collect($boxItemTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxItemModelName) {
                        $warehouseEntryBoxItemModelName::insert(
                            $chunk->map(function ($model) {
                                return array_merge($model->getAttributes(), [
                                    'created_at' => Carbon::now(),
                                    'updated_at' => Carbon::now(),
                                ]);
                            })->all()
                        );
                    });
                    // 循环触发事件写入审计
                    foreach ($boxItemTableData as $model) {
                        $model->batchInsertAfterEvent();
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
            if ($warehouseEntry->isPlatformOrder()) {
                throw new LogicException(Helper::trans('sf.platform-order-cannot-delete-here'));
            }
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

        $inboundOrderBoxesImport = new InboundOrderBoxes();
        $sheets = Excel::toArray($inboundOrderBoxesImport, $request->file('file'));
        if (!$sheets || !isset($sheets[1])) {   // 第 0 个 sheet 是填写示例， 第 1 个sheet 才是实际内容
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }
        $data = $sheets[1];
        // 去掉第一行，因为第一行是表头
        array_shift($data);

        // $data 是一个数组，每个元素是一行数据的数组， 结构是这样的： 0 => 标识号； 1 => 箱数 ；2 => sku ; 3 => 单箱数量；
        // 增加校验： 1. sku 必须存在； 2.按照标识号合并，必须一致，且必须大于 0； 3. 同标识号下的 sku 不能重复
        list($validResult, $data) = $inboundOrderBoxesImport->validateBoxData($data);
        if (!$validResult) { // 如果是有错误，返回错误文件给用户
            $url = $inboundOrderBoxesImport->generateErrorExcel($data);
            return $this->response([
                'success' => false,
                'errorFileUrl' => $url
            ], null, 422);
        }

        // 如果没有错误， 则按照 标识号进行分组， 返回分组后的数据 给前端
        $groupedData = $inboundOrderBoxesImport->groupDataByIdentifier($data);

        return $this->response([
            'success' => true,
            'data' => $groupedData
        ]);
    }
}
