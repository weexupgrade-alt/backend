<?php

namespace App\Http\Controllers\Traits;

use App\BulkWarehouseEntry;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\IndexRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\PrintRequest;
use App\Http\Requests\Traits\AdminWarehouseEntriesController\SearchRequest;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\UserReturnPlanEntryExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseEntryExcelWriter;
use App\Services\ExcelWriter\WarehouseEntryWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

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
        return WarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entries';
    }

    protected function dealCommonQueries(Request $request)
    {
        $entryId = $request->input('entryId', null);
        $userId = $request->input('userId', null);
        $isOfficialShipper = $request->input('isOfficialShipper');
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('trackingNumber');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        $resourcesQuery = $this->getResourceQuery()
            ->where('id', '>', 0)
            ->where('warehouse_id', $warehouseId)
            ->with([
                'reservation:id,start_at,reservable_id,reservable_type',
                'items:count,real_count,mounted_count'
            ]);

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

        if (isset($userId)) {
            $resourcesQuery->where('user_id', $userId);
        }
        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $resourcesQuery->whereBetween('created_at', [$from, $to]);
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
        $resourcesQuery = $this->dealCommonQueries($request);


        if ($state) {
            switch ($state) {
                case WarehouseEntry::SHOW_STATE_DELETED: // 已删除
                    $resourcesQuery = $resourcesQuery->withTrashed()->whereNotNull('deleted_at');
                    break;
                case WarehouseEntry::SHOW_STATE_STOCKING: // 已清点
                    $resourcesQuery = $resourcesQuery->whereIn('state', WarehouseEntry::ofStockTakeState())
                        ->whereHas('stockTake', function ($query) {
                            $query->whereIn('status', WarehouseEntriesStocktake::getStockingStatus());
                        });
                    break;
                default:
                    $resourcesQuery = $resourcesQuery->where('state', $state);
                    break;
            }
        }
        $resourcesQuery = $resourcesQuery->orderBy('created_at', 'desc');

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
//            $exportName = $this->getResourceModelName() == WarehouseEntry::class ? "小包头程.csv" : "大宗头程.csv";
            $exportName = WarehouseEntryExcelWriter::$name;
            $entries = $resourcesQuery->with(['items.commodity', 'warehouse'])->limit(8000)->get();
            $entries = $this->getResourceModelName() == WarehouseEntry::class
                ? WarehouseEntry::getFirstPutOnTimeBatch($entries)
                : BulkWarehouseEntry::getFirstPutOnTimeBatch($entries);
            //创建任务
            $dataRedis['list'] = (new WarehouseEntryWriter($entries, $exportName))->toDataArray();
            $user = Auth::guard('admin')->user();
            try {
                $makeData = WarehouseEntryExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'state'             => $state,
                            'entryId'           => $request->input('userId', null),
                            'isOfficialShipper' => $request->input('isOfficialShipper'),
                            'entryType'         => $request->input('entryType'),
                            'trackingNumber'    => $request->input('trackingNumber'),
                            'queryDateRange'    => $request->input('queryDateRange'),
                        ],
                        'concurrency' => WarehouseEntryExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseEntryExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseEntryExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        $resources = $resourcesQuery->paginate(request('perPage', 20));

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

        return $this->response([
            'data' => $resources,
        ]);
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
        $query->where('state', $state);

        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function show($id)
    {
        Validator::make(
            [
                'id' => $id
            ],
            [
                'id' => 'required|integer|min:1',
            ]
        )->validate();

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

        if ($warehouseEntry && $warehouseEntry->deleted_at) {
            return $this->response([], '入库单已删除', 400);
        }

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
                    $item->commodity->old_barCode = null;
                    $item->commodity->old_SKU = null;
                    if (!empty($plan = $item->commodity->commodityPlan)) {
                        $item->commodity->old_barCode = $plan->from_barCode;
                        $item->commodity->old_SKU = $plan->from_SKU;
                        unset($plan, $item->commodity->commodityPlan);
                    }
                });
            });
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
            throw new LogicException('没有查找到对应记录');
        }

        if (!$entry->canPutAway()) {
            throw new LogicException("当前头程状态 " . $entry->state . " 无法上架");
        }

        if (is_null($boxId)) {
            return $this->show($entry->id);
        } else {
            return $this->showOneBox($entry->id, $boxId);
        }
    }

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
            ->findOrFail($id);
        return view('admin.warehouse-entries.print', compact('warehouseEntry'));
    }

    public function update($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);
        $data = $request->input('data');
        // 大宗只有在清点之前，才可以修改 转运属性
        if ($warehouseEntry instanceof BulkWarehouseEntry && isset($data['is_transport'])) {
            $existStockTake = WarehouseEntriesStockTake::query()->where('source_id', $id)->exists();
            if ($existStockTake) {
                throw new LogicException("当前头程已经开始清点，不可修改转运属性");
            }
        }
        $warehouseEntry->update($data);
        return $this->response();
    }

    public function destroy($id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if ($warehouseEntry) {
            $warehouseEntry->delete();
        }

        return $this->response();
    }

    public function changeState($id, Request $request)
    {
        $questionRemark = $request->input('questionRemark');
        $trackingNumber = $request->input('trackingNumber');
        $commercialInvoiceUrl = $request->input('commercialInvoiceUrl');
        $packingListUrl = $request->input('packingListUrl');
        $customsFileUrl = $request->input('customsFileUrl');

        $warehouseEntry = $this->findResourceById($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'approved') {
            $warehouseEntry->runEvent($eventName);
            $message = '审核成功';
        }

        if ($eventName == 'approve_failed') {
            $warehouseEntry->questionRemark = $questionRemark;
            $warehouseEntry->trackingNumber = $trackingNumber;
            $warehouseEntry->commercial_invoice_url = $commercialInvoiceUrl;
            $warehouseEntry->packing_list_url = $packingListUrl;
            $warehouseEntry->customs_file_url = $customsFileUrl;
            $warehouseEntry->save();

            $warehouseEntry->runEvent($eventName);
            $message = '审核失败';
        }

        if ($eventName == 'reserved') {
            $warehouseEntry->runEvent($eventName);
            $message = '预约成功';
        }

        if ($eventName == 'cancel_reserved') {
            $warehouseEntry->runEvent($eventName);
            $message = '撤销预约成功';
        }

        return $this->response([], $message);
    }
}
