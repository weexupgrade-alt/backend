<?php

namespace App\Http\Controllers\Traits;

use App\Helper;
use App\Http\Requests\Traits\WarehouseEntriesController\IndexRequest;
use App\Http\Requests\Traits\WarehouseEntriesController\PrintRequest;
use App\Http\Requests\Traits\WarehouseEntriesController\ShowRequest;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\WarehouseEntryExcelReader;
use App\Services\AsyncTask\ExcelWriter\AdminCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ClientWarehouseEntryExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseEntryShowExcelWriter;
use App\Services\ExcelReader\BulkWarehouseEntryReader;
use App\Services\ExcelReader\WarehouseEntryReader;
use App\Services\ExcelWriter\WarehouseEntryShowWriter;
use App\Services\ExcelWriter\WarehouseEntryWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\User;
use App\Warehouse;
use App\InboundOrderStocktake;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use App\Commodity;
use App\ReturnPlanEntryBoxItem;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use App\WarehouseEntryBox;
use App\ReturnPlanEntryBox;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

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

    public function print($id, PrintRequest $request)
    {
        $warehouse_entry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity'
            ])
            ->find($id);
        if (!$warehouse_entry) {
            return $this->response([], '入库单已删除，无法打印', 403);
        }
        return view('home.warehouse-entries.print', compact('warehouse_entry'));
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
                case WarehouseEntry::SHOW_STATE_DELETED: // 已删除
                    $resourcesQuery = $resourcesQuery->withTrashed()->whereNotNull('deleted_at');
                    break;
                case WarehouseEntry::SHOW_STATE_STOCKING: // 已清点
                    $resourcesQuery = $resourcesQuery->whereIn('state', WarehouseEntry::ofStockTakeState())
                        ->whereHas('stockTake', function ($query) {
                            $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
                        });
                    break;
                case 'user_shipping':
                    $resourcesQuery = $resourcesQuery->shipping(); // 2022-12-29 21:12 导出优化 这个状态分支是化吉之前加的在此改动保留的下来
                    break;
                case WarehouseEntry::STATE_SHIPPING:
                    // 如果是运输中， 那么要排除清单中的数据
                    $resourcesQuery = $resourcesQuery->where('state', WarehouseEntry::STATE_SHIPPING)
                        ->whereDoesntHave('stockTake');
                    break;
                default:
                    $resourcesQuery = $resourcesQuery->where('state', $state);
                    break;
            }
        }
        $resourcesQuery = $resourcesQuery->orderBy('created_at', 'desc');

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $startTime = date('Y-m-d H:i:s', time());
            $user = Auth::user();
            $exportName = ClientWarehouseEntryExcelWriter::getExcelName($user->id, $warehouse->code);
            $entries = $resourcesQuery->limit(8000)->get();
            $entries = WarehouseEntry::getFirstPutOnTimeBatch($entries);
            $dataRedis['list'] = (new WarehouseEntryWriter($entries, $exportName))->toDataArray();
            try {
                $makeData = ClientWarehouseEntryExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'state'          => $state,
                            'resourcesQuery' => $resourcesQuery,
                        ],
                        'concurrency' => ClientWarehouseEntryExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                $res = (new AsyncTaskService())
                    ->redisLPush(ClientWarehouseEntryExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ClientWarehouseEntryExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
            //            return (new WarehouseEntryWriter($entries, $exportName))->download();
        }
        $resources = $resourcesQuery->paginate(request('perPage', 20));

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', WarehouseEntry::STATE_DRAFT)->count();
        $shippingCountQuery = clone $countQuery;
        $userShippingCount = $shippingCountQuery->whereIn('state', WarehouseEntry::userShippingState())->count();
        $onShelvesCountQuery = clone $countQuery;
        $onShelvesCount = $onShelvesCountQuery->where('state', WarehouseEntry::STATE_ON_SHELVES)->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();
        $stockingCountQuery = clone $countQuery;
        $stockingCount = $stockingCountQuery->whereIn('state', WarehouseEntry::ofStockTakeState())
            ->whereHas('stockTake', function ($query) {
                $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
            })->count();

        foreach ($resources as $info) {
            $wrehouseEntry = new WarehouseEntry();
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
     * @return \Illuminate\Http\JsonResponse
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
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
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

    public function changeState($id, Request $request)
    {
        try {
            $entry = $this->findResourceById($id);
            $message = null;

            $eventName = $request->input('event');

            if (!$entry) {
                throw new LogicException('头程单不存在或已删除，不能执行该操作');
            }

            if ($eventName == 'confirm' || $eventName == 'confirm_shipping') {
                if ($entry->is_official_shipper && (!$entry->commercial_invoice_url || !$entry->packing_list_url || !$entry->customs_file_url)) {
                    throw new LogicException('请补充票据地址、装箱单地址、自定义文件地址');
                }

                $entry->runEvent($eventName);
                $message = '确认成功';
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
     */
    public function batchStore(Request $request)
    {
        /** @psalm-suppress NoInterfaceProperties */
        $asyncReader = WarehouseEntryExcelReader::class;
        /** @var User|null $user */
        $user = \Auth::user();
        $reader = new WarehouseEntryReader($user->id, $asyncReader);
        try {
            $response = $reader->getCollection($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException($message);
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', $message);
            throw new LogicException($message);
        }
    }

    protected function validateRequest($request)
    {
        $isOfficial = $request->input('data.isOfficialShipper', null);
        $entryType = $request->input('data.entryType');
        $trackingNumber = Helper::removeBlank($request->input('data.trackingNumber'));

        $commercialInvoiceUrl = $request->input('data.commercialInvoiceUrl');
        $packingListUrl = $request->input('data.packingListUrl');
        $customsFileUrl = $request->input('data.customsFileUrl');
        $isTransport = $request->input('data.isTransport', false);
        $remark = $request->input('data.remark', '');

        if (is_null($isOfficial)) {
            throw new LogicException("是否至美通承运必填，请核对");
        }

        if ($isOfficial && !$commercialInvoiceUrl && !$packingListUrl && !$customsFileUrl) {
            throw new LogicException("Commercial Invoice/Packing List/Customs File required.");
        }

        if (!$isOfficial && !$trackingNumber) {
            throw new LogicException("运单号/柜号必填，请核对");
        }

        if (!WarehouseEntry::supportEntryType($isOfficial, $entryType)) {
            throw new LogicException('不支持的发货类型，请核对');
        }

        $boxes = $request->input('data.boxes');
        $boxes = collect($boxes)->filter(function ($value, $key) {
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

        $data = [
            'is_official_shipper' => $isOfficial,
            'entry_type' => $entryType,
            'trackingNumber' => $trackingNumber,
            'commercial_invoice_url' => $commercialInvoiceUrl,
            'packing_list_url' => $packingListUrl,
            'customs_file_url' => $customsFileUrl,
            'boxes' => $boxes,
            'remark' => $remark
        ];

        $data['is_transport'] = !!$isTransport;

        $request->merge([
            'data' => $data,
        ]);

        return $request->input('data');
    }

    public function store(Request $request)
    {
        $data = $this->validateRequest($request);

        DB::transaction(function () use ($data) {
            $warehouseEntryModelName = $this->getResourceModelName();

            $data['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($data);
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录item 总数
            $itemCount = 0;
            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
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
            // 保存 item 总数
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return $this->response();
    }

    public function update($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);

        if (!$warehouseEntry) {
            throw new LogicException('订单不存在，请核对');
        }

        if ($warehouseEntry->state != WarehouseEntry::STATE_DRAFT) {
            throw new LogicException('订单非草稿状态，请核对');
        }

        $data = $this->validateRequest($request);

        DB::transaction(function () use ($warehouseEntry, $data) {
            $warehouseEntry->update($data);
            $warehouseEntry->items()->delete();
            $warehouseEntry->boxes()->delete();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录 item 总数
            $itemCount = 0;
            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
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
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return $this->response();
    }

    // 已预约前修改
    public function updateBeforeShipping($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            throw new LogicException('订单不存在，请核对');
        }

        // 已确认状态和在途状态可以修改
        if ($warehouseEntry->state != WarehouseEntry::STATE_CONFIRMED && $warehouseEntry->state != WarehouseEntry::STATE_SHIPPING) {
            throw new LogicException('订单非已确认状态和在途状态，请核对');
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
            $boxes = collect($boxes)->filter(function ($value, $key) {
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
        }

        if ($remark) {
            $data['remark'] = $remark;
        }

        DB::transaction(function () use ($warehouseEntry, $data) {
            $warehouseEntry->update($data);

            if (array_key_exists('boxes', $data)) {
                $warehouseEntry->items()->delete();
                $warehouseEntry->boxes()->delete();

                $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
                $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

                // 记录商品总数
                $itemCount = 0;
                foreach ($data['boxes'] as $index => $value) {
                    $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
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
            $exportName = WarehouseEntryShowExcelWriter::getExcelName($user->id, $warehouse->code);
            $dataRedis['list'] = (new WarehouseEntryShowWriter($warehouseEntry, $exportName))->toDataArray();
            try {
                $makeData = WarehouseEntryShowExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [$id],
                        'concurrency' => WarehouseEntryShowExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseEntryShowExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseEntryShowExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        }
        return $this->response($warehouseEntry);
    }

//    public function destroy($id, Request $request)
//    {
//        $warehouseEntry = $this->findResourceById($id);
//
//        if ($warehouseEntry) {
//            $warehouseEntry->delete();
//
//            $warehouseEntryModelName = $this->getResourceModelName();
//            if ($warehouseEntryModelName == 'App\ReturnPlanEntry') {
//                $boxes = ReturnPlanEntryBox::where('entry_id', $id)->get();
//                foreach ($boxes as $box) {
//                    ReturnPlanEntryBoxItem::where('box_id', $box->id)->delete();
//                    $box->delete();
//                }
//            }
//        }
//
//        return $this->response();
//    }

//    public function requestCount(Request $request, $id)
//    {
//        $warehouseEntry = $this->findResourceById($id);
//
//        if (!$warehouseEntry) {
//            return $this->response([], '未找到对应的入库单，请核对', 400);
//        } else {
//            DB::transaction(function () use ($warehouseEntry) {
//                try {
//                    $chargeManager = $warehouseEntry->getChargeManager();
//                    $chargeManager->setMeta(['warehouse_id' => $warehouseEntry->warehouse_id]);
//                    $chargeManager->doCharge();
//                } catch (UserStatementException $exception) {
//                    return $this->response([], $exception->getMessage(), 400);
//                }
//            });
//        }
//
//        return $this->response();
//    }

    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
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
        /** @var WarehouseEntry $res */
        $res = WarehouseEntry::with('items')->find($id);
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
                    $info = WarehousesStorageCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user->id)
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
        return WarehouseEntry::class;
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
        return WarehouseEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return WarehouseEntryBoxItem::class;
    }
}
