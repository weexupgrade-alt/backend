<?php

namespace App\Http\Controllers\Traits;

use App\Helper;
use App\Services\ExcelWriter\WarehouseEntryWriter;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use App\Commodity;
use App\ReturnPlanEntryBoxItem;
use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use App\WarehouseEntryBox;
use App\ReturnPlanEntryBox;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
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

    public function print($id)
    {
        $warehouse_entry = $this->getResourceQuery()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity'
            ])
            ->find($id);
        $is_bulk = $this->getResourceModelName() . "" == "App\\BulkWarehouseEntry";

        return view('home.warehouse-entries.print', compact('warehouse_entry', 'is_bulk'));
    }

    protected function dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry)
    {
        $resourcesQuery->where('entryId', 'like', 'BA%');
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
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        $resourcesQuery = $this->getResourceQuery()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id);

        $resourcesQuery = WarehouseEntry::class === $this->getResourceModelName() ?
            $resourcesQuery->where('entryId', 'like', 'A%') :
            $this->dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry);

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
                    $_query->orWhere('entryId', 'like', '%' . $qEntryId . '%');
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

    public function index(Request $request)
    {
        $exportExcel = $request->input('exportExcel', false);
        $state = $request->input('state', WarehouseEntry::STATE_DRAFT);
        $resourcesQuery = $this->dealCommonQueries($request)->with('items');

        $countQuery = clone $resourcesQuery;

        if ($state == 'deleted') {
            $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at');
        } elseif ($state == 'user_shipping') {
            // 用户看到的 在途状态
            $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->shipping();
        } else {
            $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->where('state', $state);
        }

        if ($exportExcel) {
            $exportName = $this->getResourceModelName() == WarehouseEntry::class ? "小包头程.csv" : "大宗头程.csv";
            $entries = $resourcesQuery->limit(8000)->get();
            $entries = $this->getResourceModelName() == WarehouseEntry::class ? WarehouseEntry::getFirstPutOnTimeBatch($entries) : BulkWarehouseEntry::getFirstPutOnTimeBatch($entries);
            return (new WarehouseEntryWriter($entries, $exportName))->download();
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

        foreach ($resources as $info) {
            $name = $this->getResourceModelName() == WarehouseEntry::class ? "WarehouseEntry" : "BulkWarehouseEntry";

            $wrehouseEntry = new WarehouseEntry();
            if ($name == "BulkWarehouseEntry") {
                $wrehouseEntry = new BulkWarehouseEntry();
            }
            // 获取上架情况
            $info['put_on_at'] = '';

            $putOnAt = $wrehouseEntry->getFirstPutOnTime($info->id);
            if ($putOnAt) {
                $info['put_on_at'] = $putOnAt;
            }
        }

        return $this->response(['data' => $resources, 'meta' => compact('draftCount', 'userShippingCount', 'onShelvesCount', 'deletedCount')]);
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
            // 用户看到的 在途状态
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
        /** @psalm-suppress NoInterfaceProperties */
        return Auth::user()->commodities;
    }

    public function batchStore(Request $request)
    {
        $name = $this->getResourceModelName() == WarehouseEntry::class ? "WarehouseEntry" : "BulkWarehouseEntry";
        $entryName = 'App\Services\ExcelReader\\' . $name . 'Reader';
        $warehouseEntryReader = new $entryName();

        try {
            $sheetsReader = new MutipleSheetReader($warehouseEntryReader);
            Excel::import($sheetsReader, $request->file('file'));
            $count = $warehouseEntryReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return $this->response([], '成功上传' . $count . '条产品信息');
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

        $warehouseEntryModelName = $this->getResourceModelName();
        if ($warehouseEntryModelName == BulkWarehouseEntry::class) {
            $data['is_transport'] = !!$isTransport;
        }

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

            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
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

            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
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

                foreach ($data['boxes'] as $index => $value) {
                    $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
                    $box->entry_id = $warehouseEntry->id;
                    $box->save();

                    foreach ($value['items'] as $item) {
                        $boxItem = new $warehouseEntryBoxItemModelName([
                            'commodity_id' => $item['id'],
                            'count' => $item['count']
                        ]);
                        $box->items()->save($boxItem);
                    }

                    $warehouseEntry->boxes()->save($box);
                }
            }
        });

        return $this->response();
    }

    public function show($id)
    {
        $model = $this->getResourceModel();
        $isBulk = $model instanceof BulkWarehouseEntry;
        $warehouseEntry = $model->query()->withTrashed()
            ->with([
                'boxes' => function ($q) use ($isBulk) {
                    if ($isBulk) {
                        $q->doesntHave('order');
                    }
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

        return $this->response($warehouseEntry);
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

    public function requestCount(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);

        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        } else {
            DB::transaction(function () use ($warehouseEntry) {
                try {
                    $chargeManager = $warehouseEntry->getChargeManager();
                    $chargeManager->setMeta(['warehouse_id' => $warehouseEntry->warehouse_id]);
                    $chargeManager->doCharge();
                } catch (UserStatementException $exception) {
                    return $this->response([], $exception->getMessage(), 400);
                }
            });
        }

        return $this->response();
    }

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
        $res = WarehouseEntry::query()->find($id);
        // 拿取清点单
        $warehouseEntriesStockTakeIds = WarehouseEntriesStocktake::query()
//            ->where('status', WarehouseEntriesStocktake::STATUS_FINISHED)
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
            ->where('source_id', $res->id)
            ->pluck('id')
            ->toArray();

        // 拿取清点单详情
        $items = WarehouseEntriesStocktakeItem::query()
            ->whereIn('stocktake_id', $warehouseEntriesStockTakeIds)
            ->get();

        Helper::writeLog('debug', $items);

        $data = [];

        if ($items->isNotEmpty()) {
            // note: 这里其实有个问题，只有商品清点过后，$items 才不为空，才能展示详情
            foreach ($items as $item) {
                $commodity = $item->commodity;
                $barCode = $commodity->barCode;
                if (isset($data[$barCode])) {
                    $data[$barCode]['mounted_count'] = $data[$barCode]['mounted_count'] + $item->count;
                    $data[$barCode]['real_count'] = $data[$barCode]['count'] + $item->count;
                    $data[$barCode]['unqualified_count'] = $data[$barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $barCode;
                    $row['SKU'] = $commodity->SKU;
                    $row['declareChineseName'] = $commodity->declareChineseName;
                    $row['declareEnglishName'] = $commodity->declareEnglishName;
                    $row['count'] = $res->total_items_count;
                    $row['mounted_count'] = $item->count;
                    $row['real_count'] = $item->count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';

                    // 获取上架情况
                    $info = WarehousesStorageCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user->id)
                        ->where("commodity_id", $item->commodity_id)->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }
                    $data[$barCode] = $row;
                }
            }
        } elseif ($res->created_at <= "2023-10-22" || $items->isEmpty()) {
            // 如果订单在储位 3.0 上线之前就存在，那么应用老数据老展示详情
            // 或者是清点单为空，那么也展示老数据 --这一条主要避免清点单为空时，展示不出数据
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
