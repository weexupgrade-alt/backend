<?php

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\BatchOutboundOrders\BatchSortWithRobotRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\CancelHybridPickingRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\CancelRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\CancelRobotSortRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\FinishRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\GetRobotSortStatusRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\HeldRobotSortReleaseRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\HoldRobotSortRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\IndexRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\PrintLabelsRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\PrintPickListRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\RemoveOrderFromRobotSortRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\ResendRobotSortRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\ShowRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\SortWithRobotRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\StoreRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\UpdateRobotSortRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\WaitSortRequest;
use App\Jobs\HybridPicking\HybridPickingCreateOrderJob;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHeldRelease;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHold;
use App\Services\Business\BackendTask\BTaskRobotOrderJobNew;
use App\Services\Business\BackendTask\BTaskRobotOrderJobUpdate;
use App\Services\Business\OutboundOrder\Sorting\Logic\CreateSortingBatchService;
use App\Services\Business\OutboundOrder\Sorting\Logic\FinishSortingBatchService;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\Warehouse;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Milon\Barcode\Facades\DNS1DFacade;
use Throwable;

class BatchOutboundOrdersController extends BaseController
{
    use RobotCommonTrait;

    /**
     * @param Request $request
     * 通过Kafka连接文件服务进行批量打印Labels
     * @return JsonResponse
     * @throws LogicException|Exception
     */
    private function printLabelsByKafka(Request $request)
    {
        $ids = $request->input('ids');

        $logIDs = json_encode($ids);

        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | start');

        if (empty($ids)) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no ids found');
            throw new LogicException(Helper::trans('batch-outbound-orders.print-labels-by-kafka.no-ids-found'));
        }

        $query = OutboundOrder::query();
        $orders = $query->with([
            'items',
            'items.commodity',
            'items.commodity.warehouseStorage' => function ($query) {
                $query->orderBy('warehouse_id', 'desc');
            }
        ])->whereIn('batch_id', $ids)->get();


        if ($orders->count() == 0) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException(Helper::trans('batch-outbound-orders.print-labels-by-kafka.no-orders-found'));
        }

        //按 100 来切分，分批查询
        $orders->chunk(100)->each(function ($orderChunks) {
            $orderAndCommodityIds = collect([]);
            $orderChunks->each(function ($order) use (&$orderAndCommodityIds) {
                $order->items->each(function ($item) use (&$orderAndCommodityIds) {
                    $orderAndCommodityIds->add([$item->orderable_id, $item->commodity_id]);
                });
            });
            //由于 OrderItem 的 backlogs 方法没法预加载处理，所以此处通过手动重实现backlogs来达到预加载
            $backlogs = WarehouseStorageCommodityBacklog::query()
                ->with('container')
                ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
                ->where(function ($query) use ($orderAndCommodityIds) {
                    $orderAndCommodityIds->each(function ($item) use ($query) {
                        $query->orWhere(function ($query) use ($item) {
                            $query->where('source_id', $item[0])->where('commodity_id', $item[1]);
                        });
                    });
                })->get();
            $backlogsGrouped = $backlogs->groupBy(function ($backlog) {
                return $backlog->source_id . '|' . $backlog->commodity_id;
            });
            $orderChunks->each(function ($order) use ($backlogsGrouped) {
                //$this->items->first()->backlogs()
                $item = $order->items->first();
                $key = $order->id . '|' . $item->commodity_id;
                //$order->setRelation('backlogs', $backlogsGrouped->get($key, collect([])));
                //getSortIndexAttribute()实现相同
                //backlogs()->min('container.container_id');

                // 对储位区域和编号进行自然排序，并拿到最小的储位
                /** @psalm-suppress all */
                $minContainer = $backlogsGrouped->get($key, collect([]))->sortBy(function ($item) {
                    return $item->container->storage_area . $item->container->container_id;
                }, SORT_NATURAL)->first();
                $newSortIndex = '';
                if ($minContainer) {
                    $newSortIndex = $minContainer->container->storage_area . $minContainer->container->container_id;
                }
                $order->setRelation('newSortIndex', $newSortIndex);
            });
        });

        // 使用 newSortIndex 字段替换掉来 sortIndex 来排序
        // 使用自然排序，而非字典排序
        $orders = $orders->sortBy(function ($item) {
            return $item->newSortIndex;
        }, SORT_NATURAL);

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', $ids));
        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $task = BackendTask::whereJsonContains('params', ['taskHash' => $taskHash])->first();

        //由host选择强制重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && $request->input('retry') == $task->id) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            //任务已经存在，显示任务进度和结果
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | data : ' . $task);
            return $this->response(['task' => $task, 'error' => '']);
        }

        $imageUrls = $orders->map(function ($order) {
            return $order->sort_image_urls;
        })->flatten()->all();

        if (empty($imageUrls)) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no image urls found');
            throw new LogicException(Helper::trans('batch-outbound-orders.print-labels-by-kafka.no-image-url-found'));
        }

        $orderIds = $orders->map(function ($order) {
            return $order->orderId;
        })->flatten()->all();

        $orderIdsCount = count($orderIds);
        // 太多的订单会导致任务分发报错
        if ($orderIdsCount > AdminBatchOutboundOrderPrintLabels::MAX_ORDERS) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : too many orders , count : ' . $orderIdsCount);
            throw new LogicException(Helper::trans('batch-outbound-orders.print-labels-by-kafka.too-many-orders', ['max_order_number' => AdminBatchOutboundOrderPrintLabels::MAX_ORDERS]));
        }
        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | image urls: ' . json_encode($imageUrls));
        //创建右上角任务
        $user = \Auth::guard('admin')->user();

        $error = '';
        try {
            BTaskAdminBatchOutboundOrderPrintLabels::makeNew(
                $ids,
                $user,
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminBatchOutboundOrderPrintLabels::$concurrency
                ]
            )->trySaveTaskStarted();
            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = BTaskAdminBatchOutboundOrderPrintLabels::TYPE;
            $message['apiType'] = 'pdf-merge';
            $message['ids'] = $ids;
            $message['fileUrls'] = $imageUrls;
            $message['orderIds'] = $orderIds;

            AdminBatchOutboundOrderPrintLabels::dispatch($message);
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));
        } catch (LogicException $e) {
            $error = $e->getMessage();
        }
        return $this->response(['task' => null, 'error' => $error]);
    }


    /**
     * @desc 出库单|批量打印标签|一件代发&大宗类|分拣中、已分拣 - backendTask任务
     * @param PrintLabelsRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function printLabels(PrintLabelsRequest $request)
    {
        return $this->printLabelsByKafka($request);
    }

    /**
     * 读取分拣中、已完成 批次
     */
    public function index(IndexRequest $request)
    {
        $warehouseId = Commodity::currentWarehouse();
        $queryState = $request->input('state', OutboundOrderPickingBatch::STATE_SORTING);
        $isDeleted = $request->input('isDeleted', false); //是否查看异常订单
        $sortWith = $request->input('sortWith'); // 拣货方式
        $sortArea = $request->input('sortArea'); // 拣货区域
        $robotCompleted = $request->input('robotCompleted'); // 机器人拣货是否全部完成
        $robotJobCreated = $request->input('robotJobCreated'); // 是否创建机器人拣货作业

        // 如果 isDeleted 为 true, 则查询已删除的 BULK_PRINT_ERR 批次； 否则查询未删除的 BULK_PRINT_SUCCESS / null  批次
        $batchQuery = $isDeleted ? OutboundOrderPickingBatch::onlyTrashed()->where([
            'bulk_print_state' => OutboundOrderPickingBatch::BULK_PRINT_ERR,
        ]) : OutboundOrderPickingBatch::withoutTrashed()->where(function ($query) {
            $query->whereNull('bulk_print_state')->orWhere('bulk_print_state', OutboundOrderPickingBatch::BULK_PRINT_SUCCESS);
        })->orderBy('id', 'desc');

        $batchQuery = $batchQuery->where('warehouse_id', $warehouseId)->orderBy('id', 'desc');

        if ($sortWith) {
            $batchQuery = $batchQuery->where('sort_with', $sortWith);
        }

        if ($sortArea) {
            $batchQuery = $batchQuery->where('sort_area', $sortArea);
        }

        if (null !== $robotCompleted) {
            $batchQuery = $batchQuery->where('robot_completed', $robotCompleted);
        }

        if (null !== $robotJobCreated) {
            $batchQuery = $batchQuery->where('robot_job_created', $robotJobCreated);
        }

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }

        $batchOrders = $batchQuery->paginate(request('perPage', 20));
        foreach ($batchOrders as $b) {
            $b->makeCachedOrderItemsCount(true);
        }
        return $this->response($batchOrders);
    }


    /**
     * @param WaitSortRequest $request
     * @return JsonResponse
     * 大宗小包 待分拣订单
     */
    public function waitSort(WaitSortRequest $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $barCode = $request->input('barCode'); // barCode 或者 SKU 筛选
        $sortArea = $request->input('sortArea');
        $excludePickFailed = $request->input('excludePickFailed', false); // 排除拣货失败的出库单
        $isRobotPickable = $request->input('isRobotPickable'); // 是否可机器人拣货
        $layer = $request->input('layer', null); // 订单对应楼层

        $query = OutboundOrder::query();

        $query = $query->with(['items'])
            ->where('warehouse_id', $warehouseId)
            ->where('state', OutboundOrder::STATE_WAITING_FOR_SORT);

        if ($isRobotPickable != null) {
            if ($isRobotPickable === 'true') {
                $query = $query->where('is_robot_pickable', true);
            } else {
                $query = $query->where('is_robot_pickable', '!=', true);
            }
        }

        if ($excludePickFailed === 'true') {
            $query = $query->whereNull('pick_failed_at');
        }

        if ($queryIsMultiOrder != null) {
            $query->where('item_count', $queryIsMultiOrder == 'true' ? '>' : '=', 1);
        }

        if ($barCode) {
            // 先查询符合条件的商品ID
            $commodityIds = Commodity::where('barCode', 'like', "%$barCode%")
                ->orWhere('SKU', 'like', "%$barCode%")
                ->pluck('id')
                ->toArray();

            // 使用商品ID查询订单
            $query = $query->whereHas('items', function ($query) use ($commodityIds) {
                $query->whereIn('commodity_id', $commodityIds);
            });
        }

        if ($layer) {
            // 增加一些查询条件，加快查询速度
            $query = $query->whereHas('backlogs', function ($q) use ($layer, $warehouseId) {
                $q->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
                    ->where('warehouse_id', $warehouseId)
                    ->whereHas('container', function ($q) use ($layer, $warehouseId) {
                        $q->where('layer', $layer)
                            ->where('warehouse_id', $warehouseId);
                    });
            });
        }

        if ($sortArea) {
            $query->where('sort_area', $sortArea);
        }

        if ($queryOrderId) {
            $query->where('orderId', 'like', "%$queryOrderId%");
        }
        if ($queryUserId) {
            $query->where('user_id', $queryUserId);
        }

        if ($queryShippingChannel) {
            $query->where('shipping_channel_key', $queryShippingChannel);
        }

        if ($queryHasPackage == 'true') {
            $query->where('package_type', '!=', null);
        } elseif ($queryHasPackage == 'false') {
            $query->where('package_type', null);
        }

        $query->orderBy('stock_sufficiency', 'desc')->orderBy('id', 'desc');

        $pagination = $this->paginate(
            $query->with([
                'items.commodity', 'items.stockTake', 'shipTo', 'shipOrderAddress',
                'packingMaterial', 'warehouse', 'user', 'backlogs.container']),
            request('page', 20),
            request('perPage', 20),
            [
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
                'label_image_url'
            ]
        );

        $orders = $pagination->getCollection();
        //组装批量读取CommodityWarehouse 数据
        $orderWarehouseAndCommodityIds = [];
        foreach ($orders as $order) {
            $order->items->each(function ($item) use (&$orderWarehouseAndCommodityIds, $order) {
                $commodityIdsKey = $item->commodity_id . '-' . $order->warehouse_id;
                if (!isset($orderWarehouseAndCommodityIds[$commodityIdsKey])) {
                    $orderWarehouseAndCommodityIds[$commodityIdsKey] = [
                        'warehouse_id' => $order->warehouse_id,
                        'commodity_id' => $item->commodity_id
                    ];
                }
            });
        }
        //批量读取CommodityWarehouse 数据
        $commodityWarehouseStocks = CommodityWarehouse::multipleByWarehouseAndCommodityIdGetData($orderWarehouseAndCommodityIds);
        foreach ($orders as $order) {
            $order->backlogs->each(function ($backlog) {
                // 隐藏 backlog->container 的 appends的 total_mounted_count,can_count
                if ($backlog->container) {
                    $backlog->container->makeHidden([
                        'total_mounted_count',
                        'can_count'
                    ]);
                }
            });
            $order->getSortDetail($commodityWarehouseStocks, false);
        }

        return $this->response($pagination);
    }

    public function show($id, ShowRequest $request)
    {
        /** @var OutboundOrderPickingBatch $batchOrder */
        $batchOrder = OutboundOrderPickingBatch::find($id);

        if (empty($batchOrder)) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('batch-outbound-orders.show.batch-not-exists'));
        }

        $items = [];
        foreach ($batchOrder->orders as $order) {
            foreach ($order->items as $item) {
                $items[] = [
                    'orderId' => $order->orderId,
                    'tracking_no' => $order->tracking_no,
                    'barCode' => $item->commodity->barCode,
                    'SKU' => $item->commodity->SKU,
                    'declareChineseName' => $item->commodity->declareChineseName,
                    'declareEnglishName' => $item->commodity->declareEnglishName,
                    'count' => $item->count,
                    'totalCountByWarehouse' => $item->commodity->totalCountByWarehouse($order->warehouse_id),
                ];
            }
        }
        /** @psalm-suppress all */
        $batchOrder->items = $items; /** @phpstan-ignore-line */
        unset($batchOrder->orders);

        return $this->response($batchOrder);
    }


    /**
     * @param FinishRequest $request
     * @return JsonResponse
     * 分拣完成
     * @throws LogicException|Throwable
     */
    public function finish(FinishRequest $request): JsonResponse
    {
        /** @var OutboundOrderPickingBatch $batchOrder */
        $batchOrder = $request->input('batch');

        $service = new FinishSortingBatchService(['id' => $batchOrder->id]);
        $service->handle();

        return $this->response();
    }


    /**
     * @param CancelRequest $request
     * @return JsonResponse
     * 撤销分拣
     */
    public function cancel(CancelRequest $request)
    {
        /** @var OutboundOrderPickingBatch $batchOrder */
        $batchOrder = $request->input('batch');

        DB::transaction(function () use ($batchOrder) {
            $batchOrder->orders->each(function ($order) {
                $order->runEvent('cancel_sort');
            });
            $batchOrder->delete();
        });

        return $this->response();
    }

    /**
     * @param StoreRequest $request
     * @return JsonResponse
     * @throws LogicException
     * 创建分拣批次
     */
    public function store(StoreRequest $request): JsonResponse
    {
        $ids = $request->input('ids');
        $sortWith = $request->input('sortWith', OutboundOrderPickingBatch::SORT_WITH_MANUAL);
        $data = [
            'ids'      => $ids,
            'sortWith' => $sortWith,
            'admin_id' => auth('admin')->id(),
        ];
        $service = new CreateSortingBatchService($data);
        try {
            $batch = $service->handle();
        } catch (Throwable $e) {
            throw new LogicException($e->getMessage());
        }
        return $this->response([
            'data' => [
                'batch' => $batch
            ]
        ]);
    }

    /**
     * @desc 出库单|打印拣货单|一件代发|分拣中、已分拣 - 无backendTask任务
     * @param                        $id
     * @param PrintPickListRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function printPickList($id, PrintPickListRequest $request)
    {
        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        $batchOutboundOrder = $request->input('order');

        if (!in_array($batchOutboundOrder->state, [OutboundOrderPickingBatch::STATE_SORTED, OutboundOrderPickingBatch::STATE_SORTING])) {
            throw new LogicException(Helper::trans('batch-outbound-orders.print-pick-list.invalid-state', ['state' => $batchOutboundOrder->state]));
        }
        $orderIds = OutboundOrder::where('batch_id', $id)->pluck('id')->toArray();

        $orderItems = OrderItem::query()
            ->with([
                'orderable',
                'commodity'
            ])
            ->whereIn('orderable_id', $orderIds)
            ->orderBy('commodity_id', 'desc')
            ->get();

        $pickLists = [];
        foreach ($orderItems as $orderItem) {
            // 读出下架方案，并按照储位合并
            $backLogs = WarehouseStorageCommodityBacklog::with('commodity')->where([
                'source_id' => $orderItem->orderable_id,
                'commodity_id' => $orderItem->commodity_id,
                'status' => [WarehouseStorageCommodityBacklog::STATUS_DRAFT, WarehouseStorageCommodityBacklog::STATUS_CONFIRM],
            ])->get();
            foreach ($backLogs as $backLog) {
                if (!isset($pickLists[$backLog->warehouses_storages_id])) {
                    $pickLists[$backLog->warehouses_storages_id] = $backLog;
                } else {
                    $pickLists[$backLog->warehouses_storages_id]->count += $backLog->count;
                }
            }
        }

        $pickListsCollections = collect($pickLists);
        $groupedAndSorted = $pickListsCollections->groupBy('storage_area')->map(function ($group) {
            return $group->sortBy('container_id');
        });
        $pickLists = $groupedAndSorted->sortKeys()->collapse();
        $pickLists->each(function ($pickList) {
            $pickList->total_mounted_count = $pickList->container->total_mounted_count;
        });

        /** @psalm-suppress all */
        return $this->response(['data' => ['list' => $pickLists, 'batch_id_dns1' => DNS1DFacade::getBarcodePNG($id, "C128B", 1, 50)], 'meta' => ['id' => $id]]);
    }


    /**
     * 批量为拣货批次新建机器人作业
     * @param BatchSortWithRobotRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     * @throws GuzzleException
     * @throws LogicException
     */
    public function batchSortWithRobot(BatchSortWithRobotRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $batchOutboundOrders = $data['batchOutboundOrders'];
        $isHold = $data['isHold'] ?? false;

        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        foreach ($batchOutboundOrders as $batchOutboundOrder) {
            // 拣货类型不是机器人的直接跳过
            if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                continue;
            }

            // 给该批次上锁，状态更新完成以后解锁
            Cache::put('batch_create_robot_job_' . $batchOutboundOrder->id, 1);

            BatchOutboundOrderCreateRobotOrderJob::dispatch([
                'admin_id' => \auth('admin')->id(),
                'isHold' => $isHold,
                'batch_outbound_order_id' => $batchOutboundOrder->id,
            ]);
        }

        return $this->response();
    }

    /**
     * 新建机器人作业
     * @param SortWithRobotRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     * @throws GuzzleException
     * @throws LogicException
     */
    public function sortWithRobot(SortWithRobotRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();

        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        $batchOutboundOrder = $data['batchOutboundOrder'];
        $isHold = $data['isHold'] ?? false;

        // 给该批次上锁，状态更新完成以后解锁
        Cache::put('batch_create_robot_job_' . $batchOutboundOrder->id, 1);

        BatchOutboundOrderCreateRobotOrderJob::dispatch([
            'admin_id' => \auth('admin')->id(),
            'isHold' => $isHold,
            'batch_outbound_order_id' => $batchOutboundOrder->id,
        ]);

        return $this->response();
    }

    /**
     * 重新推送机器人作业
     * @param ResendRobotSortRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws BindingResolutionException
     */
    public function resendRobotSort(ResendRobotSortRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        $batchOutboundOrder = $data['batchOutboundOrder'];

        // 创建新建作业 Event
        $robotJobs = [];
        /** @var RobotOrderJob $robotOrderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $robotOrderJob) {
            $robotJobs[$robotOrderJob->id] = $robotOrderJob->newEvent();
        }

        $btask = BTaskRobotOrderJobNew::makeNew(
            $data['robotOrderJobIds'],
            \auth('admin')->user(),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY * 2,
            ]
        );
        $btask->dispatch('robot');

        return $this->response();
    }

    /**
     * 暂停机器人作业
     * @param HoldRobotSortRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws BindingResolutionException
     */
    public function holdRobotSort(HoldRobotSortRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();

        // 更新作业为 暂停中
        $robotOrderJobs = $data['robotOrderJobs'];
        $robotJobs = DB::transaction(function () use ($robotOrderJobs) {
            $robotJobs = [];
            /** @var RobotOrderJob $robotOrderJob */
            foreach ($robotOrderJobs as $robotOrderJob) {
                $robotOrderJob->state = RobotOrderJob::STATE_HOLDING;
                $robotOrderJob->save();
                $robotJobs[$robotOrderJob->id] = $robotOrderJob->holdEvent();
            }
            return $robotJobs;
        });

        $btask = BTaskRobotOrderJobHold::makeNew(
            $data['robotOrderJobIds'],
            \auth('admin')->user(),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY,
            ]
        );
        $btask->dispatch('robot');

        return $this->response();
    }

    /**
     * 释放暂停机器人作业
     * @param HeldRobotSortReleaseRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws BindingResolutionException
     */
    public function heldRobotSortRelease(HeldRobotSortReleaseRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();

        // 更新作业为 释放暂停中
        $robotOrderJobs = $data['robotOrderJobs'];
        $robotJobs = DB::transaction(function () use ($robotOrderJobs) {
            $robotJobs = [];
            /** @var RobotOrderJob $robotOrderJob */
            foreach ($robotOrderJobs as $robotOrderJob) {
                $robotOrderJob->state = RobotOrderJob::STATE_HELD_RELEASING;
                $robotOrderJob->save();
                $robotJobs[$robotOrderJob->id] = $robotOrderJob->holdReleaseEvent();
            }
            return $robotJobs;
        });

        $btask = BTaskRobotOrderJobHeldRelease::makeNew(
            $data['robotOrderJobIds'],
            \auth('admin')->user(),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY,
            ]
        );
        $btask->dispatch('robot');

        return $this->response();
    }

    /**
     * 取消机器人作业
     * @param CancelRobotSortRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function cancelRobotSort(CancelRobotSortRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $robotOrderJobs = $data['robotOrderJobs'];

        // 取消机器人拣货
        OutboundOrderPickingBatch::cancelRobotSort($robotOrderJobs);

        return $this->response();
    }

    /**
     * 更新机器人作业
     * @param UpdateRobotSortRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function updateRobotSort(UpdateRobotSortRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $robotOrderJobs = $data['robotJobs'];

        $robotJobs = DB::transaction(function () use ($robotOrderJobs) {
            $robotJobs = [];
            foreach ($robotOrderJobs as $robotJob) {
                /** @var RobotOrderJob $robotOrderJob */
                $robotOrderJob = $robotJob['robotOrderJob'];
                $robotOrderJob->state = RobotOrderJob::STATE_UPDATING;
                $robotOrderJob->job_priority = 0;
                // $robotOrderJob->job_priority_group = null; // 暂不启用
                $robotOrderJob->single_unit = (bool)$robotJob['single_unit'];
                $robotOrderJob->job_method = $robotOrderJob->single_unit
                    ? RobotOrderJob::JOB_METHOD_SINGLE
                    : RobotOrderJob::JOB_METHOD_STANDARD;
                $robotOrderJob->save();
                $robotJobs[$robotOrderJob->id] = $robotOrderJob->updateEvent();
            }
            return $robotJobs;
        });

        $btask = BTaskRobotOrderJobUpdate::makeNew(
            \array_column($data['robotJobs'], 'id'),
            \auth('admin')->user(),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY,
            ]
        );
        $btask->dispatch('robot');

        return $this->response();
    }

    /**
     * 从机器人拣货批次移除拣货失败、已取消的出库单
     * @param RemoveOrderFromRobotSortRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function removeOrderFromRobotSort(RemoveOrderFromRobotSortRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $robotOrderJobs = $data['robotOrderJobs'];
        $batchOutboundOrder = $data['batchOutboundOrder'];

        DB::transaction(function () use ($robotOrderJobs) {
            /** @var RobotOrderJob $robotOrderJob */
            foreach ($robotOrderJobs as $robotOrderJob) {
                // 失败、被拒绝、已取消的作业，取消对应订单的拣货
                /** @var Outboundorder $outboundOrder */
                $outboundOrder = $robotOrderJob->tasks[0]->orderable;
                $outboundOrder->runEvent('cancel_sort');

                // 删除对应的作业、子任务
                $robotOrderJob->tasks()->chunkById(1000, function ($jobs) {
                    foreach ($jobs as $job) {
                        $job->delete();
                    }
                });
                $robotOrderJob->delete();
            }
        });

        // 移除已取消、被拒绝、拣货失败的订单后，检查机器人拣货是否全部完成
        $batchOutboundOrder->checkIsRobotCompleted();

        return $this->response();
    }

    /**
     * 查询批次机器人作业状态
     * @param GetRobotSortStatusRequest $request
     * @return JsonResponse
     * @throws InvalidArgumentException
     * @throws BindingResolutionException
     */
    public function getRobotSortStatus(GetRobotSortStatusRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $perPage = $request->input('perPage', 20);
        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        $batchOutboundOrder = $data['batchOutboundOrder'];

        $robotOrderJobs = $batchOutboundOrder->robotOrderJobs()
            ->withTrashed()
            ->with([
                'tasks' => function ($query) {
                    $query->withTrashed();
                }
            ])
            ->orderByDesc('created_at')
            ->paginate($perPage);
        return $this->response($robotOrderJobs);
    }

    /**
     * 取消混合拣货作业
     * @param CancelHybridPickingRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function cancelHybridPicking(CancelHybridPickingRequest $request)
    {
        $this->checkWarehouseSupport();
        $data = $request->all();
        $hybridPickingOrderJobs = $data['hybridPickingOrderJobs'];

        // 取消混合拣货作业
        OutboundOrderPickingBatch::cancelHybridPicking($hybridPickingOrderJobs);

        return $this->response();
    }

    /**
     * 更新订单的 item_count 字段
     * @return JsonResponse
     */
    public function refreshItemCount()
    {
        // 统一使用队列异步处理，调用 UpdateItemCountCommand 脚本
        Artisan::queue('update:item-count');
        return $this->response(Helper::trans("batch-outbound-orders.refresh-item-count"));
    }
}
