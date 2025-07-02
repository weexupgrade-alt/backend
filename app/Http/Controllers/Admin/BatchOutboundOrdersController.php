<?php

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\BatchOutboundOrders\BatchSortWithRobotRequest;
use App\Http\Requests\Admin\BatchOutboundOrders\BulkPrintStateRequest;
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
use App\Jobs\Kafka\AdminBatchOutboundOrderBulkPrintLabels;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Jobs\Kafka\AdminBulkBatchOutboundOrderPrintLabels;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Scopes\BulkOrderTypeScope;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderBulkPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkBatchOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHeldRelease;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHold;
use App\Services\Business\BackendTask\BTaskRobotOrderJobNew;
use App\Services\Business\BackendTask\BTaskRobotOrderJobUpdate;
use App\ShippingChannel;
use App\Traits\ImagesToPdf;
use App\Warehouse;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Milon\Barcode\Facades\DNS1DFacade;

class BatchOutboundOrdersController extends BaseController
{
    use ImagesToPdf;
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

        if ($request->input('type') == OutboundOrder::class) {
            $query = OutboundOrder::query();
        } else {
            $query = BulkOutboundOrder::query();
        }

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
     * @param  PrintLabelsRequest  $request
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
     * @return \Illuminate\Http\JsonResponse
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
        $orderType = $request->input('orderType'); // 订单类型，必填
        $isRobotPickable = $request->input('isRobotPickable'); // 是否可机器人拣货
        $layer = $request->input('layer', null); // 订单对应楼层

        if (in_array($orderType, BulkOutboundOrder::supportOrderTypes())) {
            // 大宗订单
            $query = BulkOutboundOrder::query()->withoutGlobalScope(BulkOrderTypeScope::class);
        } else {
            // 小包订单
            $query = OutboundOrder::query();
        }

        $query = $query->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->with(['items', 'hasManyItems', 'boxes.items'])
            ->where('warehouse_id', $warehouseId)
            ->where('state', OutboundOrder::STATE_WAITING_FOR_SORT)
            ->where('order_type', $orderType);

        if ($isRobotPickable != null) {
            if ($isRobotPickable === 'true') {
                $query = $query->where('is_robot_pickable', true);
            } else {
                $query = $query->where('is_robot_pickable', '!=', true);
            }
        }

        if ($excludePickFailed === 'true') {
            $query = $query->whereNull('robot_pick_failed_at');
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
            $query = $query->whereHas('backlogs.container', function ($q) use ($layer) {
                $q->where('layer', $layer);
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

        if ($queryHasPackage != null) {
            $query->where('is_package', $queryHasPackage == 'true' ? true : false);
        }

        $query->orderBy('stock_sufficiency', 'desc')->orderBy('id', 'desc');

        // 大宗订单
        if (in_array($orderType, BulkOutboundOrder::supportOrderTypes())) {
            $pagination = $this->paginate(
                $query->with([
                    'hasManyItems.commodity',
                    'items.commodity',
                    'items.stockTake',
                    'shipTo',
                    'shipOrderAddress',
                    'packingMaterial',
                    'warehouse',
                    'user',
                    'backlogs.container',
                ]),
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
        } else {
            // 小包订单
            $pagination = $this->paginate(
                $query->with([
                    'hasManyItems.commodity',
                    'items.commodity',
                    'items.stockTake',
                    'shipTo',
                    'shipOrderAddress',
                    'packingMaterial',
                    'warehouse',
                    'user',
                    'backlogs.container',
                ]),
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
            foreach ($orders as $order) {
                $order->getSortDetail();
            }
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
     * @return \Illuminate\Http\JsonResponse
     * 分拣完成
     */
    public function finish(FinishRequest $request)
    {
        /** @var OutboundOrderPickingBatch $batchOrder */
        $batchOrder = $request->input('batch');

        $batchOrder->runEvent('finish_sort');
        return $this->response();
    }


    /**
     * @param $id
     * @return \Illuminate\Http\JsonResponse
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
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 创建分拣批次
     */
    public function store(StoreRequest $request)
    {
        $ids = $request->input('ids');
        $orderType = $request->input('orderType');
        $sortWith = $request->input('sortWith', OutboundOrderPickingBatch::SORT_WITH_MANUAL);
        $query = $orderType == OutboundOrder::TYPE_OUTBOUND_ORDER ? OutboundOrder::query() : BulkOutboundOrder::query();
        $ordersQuery = $query->whereIn('id', $ids);
        // 后面要用到下架方案，提前关联出来提升性能
        $ordersQuery->with(['backlogs.container']);
        // 机器人分拣默认跳过机器人拣货失败的订单
        if ($sortWith == OutboundOrderPickingBatch::SORT_WITH_ROBOT) {
            $ordersQuery->whereNull('robot_pick_failed_at');
        }
        if ($ordersQuery->count() == 0) {
            throw new LogicException(Helper::trans('batch-outbound-orders.store.no-valid-orders'));
        }
        /** @var OutboundOrder[]|BulkOutboundOrder[] $orders */
        $orders = $ordersQuery->get();

        // 查询本批次的订单，对应的储位层级
        $layer = [];
        foreach ($orders as $order) {
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            foreach ($order->backlogs as $backlog) {
                $layer[] = $backlog->container->layer;
            }
            // 每个订单都去重一次，防止超大订单量的批次内存溢出。
            $layer = array_unique($layer);
        }

        /** @var OutboundOrderPickingBatch $batch */
        $batch = null;
        DB::transaction(function () use ($orderType, $orders, $sortWith, &$batch, $layer) {
            $batch = new OutboundOrderPickingBatch();
            $batch->batchable_type = $orderType == OutboundOrder::TYPE_OUTBOUND_ORDER ? OutboundOrder::class : BulkOutboundOrder::class;
            $batch->sort_with = $sortWith;
            $batch->layer = $layer;
            $batch->save();

            /** @psalm-suppress InvalidArgument */
            $batch->orders()->saveMany($orders);

            $warehouseId = null;

            $areaRack = 0; // 流通区发货 SKU 数
            $areaStack = 0; // 密集区发货 SKU 数
            foreach ($orders as $order) {
                if ($orderType == OutboundOrder::TYPE_OUTBOUND_ORDER) {
                    // 校验：如果订单有 label ，但是未打水印，不能创建批次
                    // 如果未打过水印，那么 label 地址是类似: /label-of-images/2023/10/label-image-of-3197-O800002310100005
                    // 如果打过了水印，label 地址是类似：/label-of-pdfs/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf
                    if ($order->getAttribute('label_image_url') && strpos($order->getAttribute('label_image_url'), $order->orderId) !== false) {
                        $order->labelImageWatermarkByKafka();
                        throw new LogicException(Helper::trans('batch-outbound-orders.store.label-watermarking', ['order_id' => $order->orderId]));
                    }
                    // 校验是否库存充足
                    $order->getSortDetail();
                    foreach ($order->items as $item) {
                        // 判断每个 sku 是否都库存充足，如果不充足，不能创建
                        if ($item->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                            throw new LogicException(Helper::trans('batch-outbound-orders.store.insufficient-stock', ['order_id' => $order->orderId, 'sku' => $item->commodity->SKU]));
                        }

                        // 统计发货区域
                        $storageArea = Commodity::getOutboundAreaStatic($item->commodity_id, $warehouseId ?? $order->warehouse->id);
                        if (Warehouse::AREA_RACK == $storageArea) {
                            $areaRack++;
                        } elseif (Warehouse::AREA_STACK == $storageArea) {
                            $areaStack++;
                        }

                        // 拣货类型为机器人时，判断储位 id 是否在允许的范围之内
                        if (OutboundOrderPickingBatch::SORT_WITH_ROBOT == $sortWith) {
                            RobotOrderJob::checkStorageAvailable($order, $item->commodity_id, $storageArea);
                        }
                    }
                } else {
                    foreach ($order->hasManyItems as $item) {
                        // 判断每个 sku 是否都库存充足，如果不充足，不能创建
                        if ($item->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                            throw new LogicException(Helper::trans('batch-outbound-orders.store.insufficient-stock', ['order_id' => $order->orderId, 'sku' => $item->commodity->SKU]));
                        }
                    }

                    $commodityIds = $order->items->pluck('commodity_id')->unique();
                    foreach ($commodityIds as $commodityId) {
                        // 统计发货区域
                        $storageArea = Commodity::getOutboundAreaStatic($commodityId, $warehouseId ?? $order->warehouse->id);
                        if (Warehouse::AREA_RACK == $storageArea) {
                            $areaRack++;
                        } elseif (Warehouse::AREA_STACK == $storageArea) {
                            $areaStack++;
                        }
                        // 拣货类型为机器人时，判断储位 id 是否在允许的范围之内
                        if (OutboundOrderPickingBatch::SORT_WITH_ROBOT == $sortWith) {
                            RobotOrderJob::checkStorageAvailable($order, $commodityId, $storageArea);
                        }
                    }
                }

                // 删除掉多余属性
                unset($order->items);
                unset($order->sufficiency);

                if (is_null($warehouseId)) {
                    $warehouseId = $order->warehouse_id;
                }
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException(Helper::trans('batch-outbound-orders.store.different-warehouse', ['warehouse1' => $warehouseId, 'warehouse2' => $order->warehouse->id]));
                }
                $order->runEvent('sort');
            }

            // 流通区拣货
            if (0 != $areaRack && 0 == $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_RACK;
                // 密集区拣货
            } elseif (0 == $areaRack && 0 != $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_STACK;
                // 混合拣货
            } elseif (0 != $areaRack && 0 != $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_MIX;
            }

            $batch->warehouse_id = $warehouseId;
            $batch->save();

            /** @psalm-suppress InvalidArgument */
            $this->verifyShippingChannelExclusivity($orders);
        });

        // 混合分拣模式，触发创建混合分拣作业的异步任务
        if (OutboundOrderPickingBatch::SORT_WITH_HYBRID == $batch->sort_with) {
            // 给该批次上锁，状态更新完成以后解锁
            Cache::put('batch_create_hybrid_job_' . $batch->id, 1);

            HybridPickingCreateOrderJob::dispatch([
                'admin_id' => \auth('admin')->id(),
                'outbound_order_picking_batch_id' => $batch->id,
            ]);
        }

        return $this->response([
            'data' => [
                'batch' => $batch
            ]
        ]);
    }

    /**
     * 检查创建小包分拣批次时是否有独占渠道
     * @param \Illuminate\Support\Collection $orders
     * @return void
     * @throws LogicException
     */
    private function verifyShippingChannelExclusivity($orders)
    {
        // 去掉渠道显性判断 PAC_SS 6. 统计不能和其他渠道一起分拣的订单数量
        // 去掉渠道显性判断 ZIPTO_HD_LTL 5. 统计不能和其他渠道一起分拣的订单数量
        $exclusivityCount = 0;
        $exclusivityChannel = [];
        $orderShippingChannelKeys = $orders->map(function ($order) use (&$exclusivityCount, &$exclusivityChannel) {
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $order->getShippingChannel();
            if ($shippingChannel && !$shippingChannel->canSortWithOhterChannel()) { /** @phpstan-ignore-line */
                $exclusivityChannel[] = $order->shipping_channel_key;
                $exclusivityCount++;
            }
            return $order->shipping_channel_key;
        });

        // 如果存在多个渠道
        if ($orderShippingChannelKeys->unique()->count() > 1) {
            // #1979  PAC_SS 自定义渠道不能和非自定义渠道订单一起分拣
            // #1979 ZIPTO_HD_LTL 不能和其它渠道订单一起分拣
            if ($exclusivityCount > 0) {
                $exclusivityChannelStr = implode(',', array_unique($exclusivityChannel));
                throw new LogicException(Helper::trans('batch-outbound-orders.store.exclusive-channel', ['channels' => $exclusivityChannelStr]));
            }
        }
    }


    /**
     * @deprecated
     * 通过Kafka连接文件服务进行批量打印Labels
     */
    private function bulkPrintLabelsByKafka($batchId, $isRetry = false)
    {
        $logIDs = $batchId;

        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | start');

        if (!$batchId) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no id found');
            throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels-by-kafka.no-id-found'));
        }

        $orders = BulkOutboundOrder::with([
            'items',
            'items.commodity',
            'items.commodity.warehouseStorage' => function ($query) {
                $query->orderBy('warehouse_id', 'desc');
            }
        ])->where('batch_id', $batchId)->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels-by-kafka.no-orders-found'));
        }

        $orders = $orders->sortBy('sortIndex');

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE . $batchId);
        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        if ($task) {
            if ($isRetry) {
                $task->delete();
            } else {
                throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels-by-kafka.task-exists'));
            }
        }

        $labelUrls = [];
        $orderLabelIndex = [];
        foreach ($orders as $order) {
            if ($order->label_image_url) {
                $labelUrls[] = $order->label_image_url;
                $orderLabelIndex[] = [$order->orderId, 1];
            }
        }

        if (empty($labelUrls)) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no label urls found');
            throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels-by-kafka.no-label-urls-found'));
        }

        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | image urls: ' . json_encode($labelUrls));
        //创建右上角任务
        $user = \Auth::guard('admin')->user();


        BTaskAdminBatchOutboundOrderBulkPrintLabels::makeNew(
            [$batchId],
            $user,
            [
                'taskHash' => $taskHash,
                'concurrency' => BTaskAdminBatchOutboundOrderBulkPrintLabels::$concurrency
            ]
        )->trySaveTaskStarted();
        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE;
        $message['apiType'] = 'pdf-merge';
        $message['ids'] = $batchId;
        $message['fileUrls'] = $labelUrls;
        $message['orderLabelIndex'] = $orderLabelIndex;

        AdminBatchOutboundOrderBulkPrintLabels::dispatch($message);
        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));

        return true;
    }


    /**
     * @deprecated
     * @param BulkPrintStateRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 用于大宗类型的批次，轮询 label 是否打印成功
     */
    public function printState(BulkPrintStateRequest $request)
    {
        $batchId = $request->input('id');

        /** @var OutboundOrderPickingBatch $batch */
        $batch = OutboundOrderPickingBatch::withTrashed()->find($batchId);

        if (!$batch) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('batch-outbound-orders.print-state.batch-not-exists'));
        }
        if ($batch->batchable_type !== BulkOutboundOrder::class) {
            throw new LogicException(Helper::trans('batch-outbound-orders.print-state.invalid-batch-type'));
        }

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE . $batchId);
        Helper::writeLog('kafka_batch_bulk_print_labels', $batchId . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        if (!$task) {
            throw new LogicException(Helper::trans('batch-outbound-orders.print-state.task-not-exists'), 400);
        }

        if ($task->status == BackendTask::STATUS_ENDED && !isset($task->params['error'])) {
            $result = [];
            $result['status'] = 'finished';
            $result['url'] = $task->params['result']['pdf']['oss'];
            return $this->response($result);
        } else {
            if (!isset($task->params['error'])) {
                $result = [];
                $result['status'] = 'printing';
                $result['progress'] = isset($task->params['progress']) ? (int)$task->params['progress']['result'] : 0;
                return $this->response($result);
            } else {
                $result = [];
                $result['status'] = 'failed';
                $result['error'] = $task->params['error'];
                return $this->response($result);
            }
        }
    }

    /**
     * @desc 出库单|打印拣货单|一件代发|分拣中、已分拣 - 无backendTask任务
     * @param                        $id
     * @param  PrintPickListRequest  $request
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
        if ($batchOutboundOrder->batchable_type == BulkOutboundOrder::class) {
            throw new LogicException(Helper::trans('batch-outbound-orders.print-pick-list.invalid-batch-type'));
        }

        $orderItems = OrderItem::query()
            ->with([
                'orderable',
                'commodity'
            ])
            ->whereHasMorph('orderable', [OutboundOrder::class], function (Builder $query) use ($id) {
                $query->where('batch_id', $id);
            })
            ->orderBy('commodity_id', 'desc')
            ->get();

        $pickLists = [];
        foreach ($orderItems as $orderItem) {
            // 读出下架方案，并按照储位合并
            $backLogs = WarehouseStorageCommodityBacklog::with('commodity')->where([
                'source_id' => $orderItem->orderable_id,
                'commodity_id' => $orderItem->commodity_id,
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

        return $this->response(['data' => ['list' => $pickLists, 'batch_id_dns1' => DNS1DFacade::getBarcodePNG($id, "C128B", 1, 50)], 'meta' => ['id' => $id]]);
    }

    /**
     * 大宗打印标签
     * @deprecated
     * @throws LogicException
     */
    public function bulkPrintLabels(Request $request)
    {
        helper::deprecatedLog(__METHOD__);

        $ids = $request->input('ids');
        $count = count($ids);

        if (!$count || !$ids) {
            throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels.no-batches-selected'));
        }

        // 遍历每一个id，查到批次，校验看是否都打印完成
        foreach ($ids as $id) {
            /** @var OutboundOrderPickingBatch $batch */
            $batch = OutboundOrderPickingBatch::withTrashed()->find($id);
            if ($batch->bulk_print_state != OutboundOrderPickingBatch::BULK_PRINT_SUCCESS) {
                throw new LogicException(Helper::trans('batch-outbound-orders.bulk-print-labels.label-not-merged', ['id' => $id, 'state' => $batch->bulk_print_state]));
            }
        }

        return $this->batchPrintLabelsByKafka($ids, $request);
    }

    /**
     * @desc 通过Kafka连接文件服务进行批量打印Labels
     * @deprecated
     * @param           $ids
     * @param  Request  $request
     * @return JsonResponse
     * @throws LogicException|Exception
     */
    private function batchPrintLabelsByKafka($ids, Request $request)
    {

        $logIDs = json_encode($ids);

        Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | start');

        if (empty($ids)) {
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | exited with an error : no ids found');
            throw new LogicException(Helper::trans('batch-outbound-orders.batch-print-labels-by-kafka.no-ids-found'));
        }

        $orders = OutboundOrderPickingBatch::whereIn('id', $ids)->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException(Helper::trans('batch-outbound-orders.batch-print-labels-by-kafka.no-orders-found'));
        }

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBulkBatchOutboundOrderPrintLabels::TYPE . join('|', $ids));
        Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $task = BackendTask::whereJsonContains('params', ['taskHash' => $taskHash])->first();
        //由host选择强制重试 | 如果任务一直卡在300那就不会重新创建一个新的任务 | 直到任务超时结束才会触发重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && $request->input('retry') == $task->id) {
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            //任务已经存在，显示任务进度和结果
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | data : ' . $task);
            return $this->response(['task' => $task, 'error' => '']);
        }

        foreach ($orders as $order) {
            $imageUrls[] = $order['label_url'];
        }
        if (empty($imageUrls)) {
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | exited with an error : no image urls found');
            throw new LogicException(Helper::trans('batch-outbound-orders.batch-print-labels-by-kafka.no-image-urls-found'));
        }

        Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | image urls: ' . json_encode($imageUrls));
        //创建右上角任务
        $user = \Auth::guard('admin')->user();

        $error = '';
        try {
            BTaskAdminBulkBatchOutboundOrderPrintLabels::makeNew(
                $ids,
                $user,
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminBulkBatchOutboundOrderPrintLabels::$concurrency
                ]
            )->trySaveTaskStarted();
            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = BTaskAdminBulkBatchOutboundOrderPrintLabels::TYPE;
            $message['apiType'] = 'pdf-merge';
            $message['ids'] = $ids;
            $message['fileUrls'] = $imageUrls;

            AdminBulkBatchOutboundOrderPrintLabels::dispatch($message);
            Helper::writeLog('kafka_bulk_batch_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));
        } catch (LogicException $e) {
            $error = $e->getMessage();
        }

        return $this->response(['task' => null, 'error' => $error]);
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
                /** @var Outboundorder|BulkOutboundOrder $outboundOrder */
                $outboundOrder = $robotOrderJob->tasks[0]->orderable;
                $outboundOrder->runEvent('cancel_sort');

                // 删除对应的作业、子任务
                $robotOrderJob->tasks()->each(function ($job) {
                    $job->delete();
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
}
