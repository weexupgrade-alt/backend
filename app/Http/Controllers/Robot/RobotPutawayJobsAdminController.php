<?php

namespace App\Http\Controllers\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\Robot\RobotCreateOrderTransferRequest;
use App\Http\Requests\Admin\Robot\RobotCreateTransferRequest;
use App\Http\Requests\Admin\Robot\RobotDoPutAwayRequest;
use App\Http\Requests\Admin\Robot\RobotPutawayJobRequest;
use App\Http\Requests\Admin\Robot\RobotPutawayJobTaskRequest;
use App\Http\Requests\Admin\Robot\RobotRetryPutAwayRequest;
use App\Http\Requests\Admin\Robot\RobotTransferStocktakeRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntrySearchRequest;
use App\Http\Requests\Admin\Robot\RobotWarehouseEntryStocktakeRequest;
use App\Http\Requests\Admin\WarehousesStorage\GetStockTakeRequest;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Models\WarehouseStorageRobotTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Scopes\DataAccessScope;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobConfirm;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
use App\Services\Business\Inventory\StockTakeManager\RobotBulkWarehouseEntriesNonTransportStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotTransferStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\Validation\WarehouseAcl;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;

class RobotPutawayJobsAdminController extends Controller
{
    use ChainQuerySearch;
    use RobotCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    protected function getJob($id, $type = 'id')
    {
        $job = RobotPutawayJob::where($type, $id)->first();
        if (!$job) {
            throw new LogicException(Helper::trans('robot-putaway-jobs.get-job.not-found'));
        }
        return $job;
    }

    public function index(RobotPutawayJobRequest $request)
    {
        $searchList = [
            'equals' => ['id', 'state','source_type','warehouse_id','admin_id','robot_id','tote_id','stocktake_id','order_sn'],
            'like' => [],
            'between' => ['job_date'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJob::query(), $request, $searchList);
        // 料箱编码
        if (null != $request->input('tote_sn')) {
            $query->whereHas('tote', function ($sub) use ($request) {
                $sub->where('tote_sn', $request->input('tote_sn'));
            });
        }
        // 商品编码
        if (null != $request->input('sku_or_barcode')) {
            $query->whereHas('tasks', function ($sub) use ($request) {
                $sub->where(function ($subQuery) use ($request) {
                    $subQuery->orWhere('item_no', $request->input('sku_or_barcode'));
                    $subQuery->orWhere('item_upc', $request->input('sku_or_barcode'));
                });
            });
        }

        $res = $query->with(['tasks','tote'])
                ->orderByDesc('created_at')
                ->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function detail(RobotPutawayJobRequest $request)
    {
        $searchList = [
            'equals' => ['id','stocktake_id'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJob::query(), $request, $searchList);
        $job = $query->with(['tasks','tote'])->get();
        return $this->response($job);
    }

    public function task(RobotPutawayJobTaskRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area','item_no','item_upc'],
            'like' => [],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(RobotPutawayJobTask::query(), $request, $searchList);
        $res = $query
            ->orderByDesc('created_at')
            ->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function warehouseEntryGetStockTake(GetStockTakeRequest $request)
    {
        $searchList = [
            'equals' => ['source_type|source', 'source_id'],
        ];

        $query = $this->chainQueryWithRequest(InboundOrderStocktake::query(), $request, $searchList);
        $res = $query->where('is_robot_job', true)
            ->orderByDesc('status')
            ->orderByDesc('created_at')
            ->with(['items.commodity'])
            ->get();

        // 添加关联的机器人任务
        $res->each(function ($stocktake) {
            $stocktake['job'] = RobotPutawayJob::where('stocktake_id', $stocktake['id'])->first();
        });

        return $this->response($res);
    }

    /**
     * 机器人头程上架搜索可用头程
     */
    public function warehouseEntrySearch(RobotWarehouseEntrySearchRequest $request)
    {
        $entryId = $request->input('id');
        $boxId = null;
        //entryId 传入值可能为 entyId 或者 entryId.boxId
        $entryArray = explode(".", $entryId);
        if (count($entryArray) != 1) {
            //表明传入值是entryId.boxIndexId
            $entryId = $entryArray[0];
            $boxId = $entryArray[1];
        }

        /** @var InboundOrder $entry */
        $entry = InboundOrder::query()
            ->where('entryId', $entryId)->with([
                'boxes' => function ($q) use ($boxId) {
                    if ($boxId) {
                        $q->where('boxId', $boxId);
                    }
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity' => function ($query) {
                    $query->withoutGlobalScope(DataAccessScope::class);
                }
            ])
            ->first();

        if (!$entry) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-search.not-found'));
        }

        // 检查订单所在仓库与当前登录仓库是否一致
        WarehouseAcl::validateOrderWarehouseOwnership($entry->warehouse_id);

        if (!$entry->canPutAway()) {
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-search.invalid-state', ['state' => $entry->state]));
        }
        $boxes = [] ;
        $entry->boxes->each(function ($box) use ($entry, &$boxes) {
            $boxArray = $box->toArray();
            $boxArray['items'] = [];
            foreach ($box->items as $item) {
                $item->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
                // 获取商品储位信息
                $shelveManager = new ShelvesManager(
                    'commodity',
                    $item->commodity_id,
                    $entry->warehouse_id,
                    $entry->total_items_count,
                    ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                    $entry->id
                );
                // 根据储位信息判断是否可以使用机器人
                $warehouseStorage = $shelveManager->getAvailableWarehouseStorage();
                $item['canUseRobot'] = false;
                if ($warehouseStorage) {
                    $canCount = $warehouseStorage->sum('can_count');
                    // 同时考虑已清点未上架的产品数量
                    $onTheWayCount = RobotPutawayJobTask::whereIn('state', RobotPutawayJobTask::getStockingState())
                            ->where("commodity_id", $item->commodity_id)
                            ->sum('task_qty');
                    $canCount = $canCount - $onTheWayCount;
                    $item['canUseRobot'] = boolval($canCount > 0);
                    $item['warehouseStorage'] = array_merge([], $warehouseStorage->toArray()); // 确保返回的json中是数组
                    $item['warehouseStorageAvailable'] = $canCount; //所有储位可上架空间
                    $boxArray['items'][] = $item;
                }

                // 追溯合并前的 SKU
                $item->commodity->old_barCode = $item->commodity->platformBarCodes;
                $item->commodity->old_SKU = $item->commodity->platformBarCodes;
            }
            if (!empty($boxArray['items'])) {
                $boxes[] = $boxArray;
            }
        });
        if (empty($boxes)) {
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-search.no-available-storage'));
        }
        // 修改返回的头程 boxes 属性，只返回可用机器人的数据
        $res = $entry->toArray();
        $res['boxes'] = $boxes;

        return $this->response($res);
    }

    /**
     * 机器人头程创建清点数据
     */
    public function warehouseEntryStocktake(RobotWarehouseEntryStocktakeRequest $request)
    {
        $commodities = $request->input('commodities');
        $sourceId = $request->input('source_id');
        $sourceType = $request->input('source_type');
        $containerStandard = $request->input('container_standard');
        $hasLiveUnloadingCharge = $request->input('has_live_unloading_charge');
        $loadType = $request->input('loadType', null);
        if (
            !in_array(
                $sourceType,
                [
                    InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                    InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
                ]
            )
        ) {
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-stocktake.invalid-source-type'));
        }

        /** @var StockTakeManager $managerClass */
        $managerClass = InboundOrderStocktake::getRobotStockTakeManager($sourceType);

        // $commodities, $sourceType, $sourceId, $toteId, $containerStandard = null, $hasLiveUnloadingCharge = false, $loadType = null

        // 机器人部分参数
        $toteId = $request->input('tote_id');
        /** @var RobotWarehouseEntriesStockTakeManager|RobotBulkWarehouseEntriesNonTransportStockTakeManager $manager */
        $manager = new $managerClass($commodities, $sourceType, $sourceId, $toteId, $containerStandard, $hasLiveUnloadingCharge, $loadType);
        // 存储数据
        $manager->stockTake();
        return $this->response();
    }
    /**
     * 机器人头程请求重试上架任务
     */
    public function warehouseEntryRetryPutAwayJob(RobotRetryPutAwayRequest $request)
    {
        $job = $this->getJob($request->input('job_id'));
        if ($job->isState(RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED)) {
            $job->completeJob();
        } else {
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-retry-putaway-job.invalid-state'));
        }
        return $this->response();
    }

    /**
     * 机器人头程请求Locus上架任务
     */
    public function warehouseEntryDoPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        DB::transaction(function () use ($stocktakeId) {
            $job = $this->getJob($stocktakeId, 'stocktake_id');
            $eventId = $job->confirmJob();
            $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew(
                [$job->id],
                auth('admin')->user(),
                ['eventlogs' => [$job->id => $eventId] ]
            );
            $btask->dispatch('robot');
        });
        return $this->response();
    }

    /**
     * 机器人头程请求Locus取消上架任务
     */
    public function warehouseEntryCancelPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        DB::transaction(function () use ($stocktakeId) {
            $job = $this->getJob($stocktakeId, 'stocktake_id');
            $eventId = $job->cancelJob();
            $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew(
                [$job->id],
                auth('admin')->user(),
                ['eventlogs' => [$job->id => $eventId] ]
            );
            $btask->dispatch('robot');
        });
        return $this->response();
    }

    /**
     * 机器人流通区补货
     */
    public function createTransfer(RobotCreateTransferRequest $request)
    {
        $container = WarehouseStorage::where('id', $request->input('storage_id'))->first();
        $task = [];
        DB::transaction(function () use ($container, &$task) {
            $commodity = $container->commodity;
            // 先查看有无进行中任务：
            $task = WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER);
            if (!$task) {
                // 如果该储位有其他未完成的下架任务，不能发起补货
                if ($container->backlogs()->sum('count') > 0) {
                    throw new LogicException(Helper::trans('robot-putaway-jobs.create-transfer.pending-tasks', ['container_id' => $container->container_id]));
                }
                // 需要转移的数量 = 需求数量 - 已有数量
                $transferCount = $container->maxcount - $container->total_mounted_count;
                $task = WarehouseStorageRobotTask::generate(
                    $container->commodity_id,
                    $transferCount,
                    $container->warehouse_id,
                    $container->id,
                    WarehouseStorageRobotTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER
                );
            }
            $task['backlogs'] = $task->backLogsGroupByContainer();
            $task['commodity'] = $task->commodity;
        });
        return $this->response($task);
    }

    /**
     * 机器人出库单补货
     */
    public function createOrderTransfer(RobotCreateOrderTransferRequest $request)
    {
        $order_id = $request->input('order_id');
        $item_id = $request->input('item_id');
        $order = OutboundOrder::find($order_id);
        $orderItem = OrderItem::find($item_id);
        $commodity = $orderItem->commodity;
        // 先查看有无未完成的任务：
        $task = WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER, $order_id);
        if ($task && $task->count == 0) { //如果为0，则取消掉，使得能够重新计算最多能补满多少
            $task->runEvent('cancel');
            $task = null;
        }
        if (!$task) {
            $container = WarehouseStorage::where([
                'warehouse_id' => $order->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
            ])->first();
            // 如果该储位有其他未完成的下架任务，不能发起补货
            if ($container->backlogs()->sum('count') > 0) {
                throw new LogicException(Helper::trans('robot-putaway-jobs.create-order-transfer.pending-tasks'));
            }
            // 最大转移数量，直接补满
            $transferCount = $container->maxcount - $container->getTotalMountedCountAttribute() > 0 ?
                $container->maxcount - $container->getTotalMountedCountAttribute() : 0;
            // 生成补货方案
            $task = WarehouseStorageRobotTask::generate(
                $commodity->id,
                $transferCount,
                $order->warehouse_id,
                $order_id,
                WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER
            );
        }
        $task['backlogs'] = $task->backLogsGroupByContainer();
        $task['commodity'] = $task->commodity;
        return $this->response($task);
    }

    /**
     * 机器人补货创建清点数据
     */
    public function transferStocktake(RobotTransferStocktakeRequest $request)
    {
        $commodities = $request->input('commodities');
        $sourceId = $request->input('source_id');
        $sourceType = $request->input('source_type');

        // 机器人部分参数
        $toteId = $request->input('tote_id');
        $manager = new RobotTransferStockTakeManager($commodities, $sourceType, $sourceId, $toteId);
        // 存储数据
        $manager->stockTake();
        return $this->response();
    }

    /**
     * 机器人补货请求Locus上架任务
     */
    public function transferDoPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        DB::transaction(function () use ($stocktakeId) {
            $job = $this->getJob($stocktakeId, 'stocktake_id');
            $eventId = $job->confirmJob();
            $btask = BTaskRobotTransferPutawayJobConfirm::makeNew(
                [$job->id],
                auth('admin')->user(),
                ['eventlogs' => [$job->id => $eventId] ]
            );
            $btask->dispatch('robot');
        });
        return $this->response();
    }

    /**
     * 机器人补货请求Locus取消上架任务
     */
    public function transferCancelPutAwayJob(RobotDoPutAwayRequest $request)
    {
        $stocktakeId = $request->input('stocktake_id');
        DB::transaction(function () use ($stocktakeId) {
            $job = $this->getJob($stocktakeId, 'stocktake_id');
            $eventId = $job->cancelJob();
            $btask = BTaskRobotTransferPutawayJobCancel::makeNew(
                [$job->id],
                auth('admin')->user(),
                ['eventlogs' => [$job->id => $eventId] ]
            );
            $btask->dispatch('robot');
        });
        return $this->response();
    }
}
