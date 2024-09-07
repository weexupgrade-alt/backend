<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\WarehouseStorageTask\CanTransferListRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishBulkCommodityRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishCommodityRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\IndexRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\ShowRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\TransferSearchRequest;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\RecommendWarehouseStorage;
use App\Rules\IntegerArray;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WarehouseStorageTaskController extends BaseController
{
    public function index(IndexRequest $request)
    {
        // 进行参数验证
        Validator::make(
            $request->all(),
            [
                'queryUserIds' => [new IntegerArray("queryUserIds", 80000, 90000)],
                'queryDateRange' => [
                    'string',
                ],
            ],
        )->validate();

        // 任务类型
        $sourceType = $request->input('source_type', null);
        $status = $request->input('status', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $barCode = $request->input('barCode', null);
        $queryUserIds = $request->input('queryUserIds', null);
        // 创建时间搜索
        $queryDateRange = $request->input('queryDateRange');
        $query = WarehouseStorageTask::query();
        if ($sourceType) {
            $bulkToCommoditySource = [
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            ];
            if (in_array($sourceType, $bulkToCommoditySource)) {
                $query->whereIn('source_type', $bulkToCommoditySource);
            } else {
                $query->where('source_type', $sourceType);
            }
        }
        if ($queryUserIds) {
            $query->whereIn('user_id', explode(',', $queryUserIds));
        }
        if ($status) {
            $query->where('status', $status);
        }
        // 创建时间搜索
        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }
        $query->with(['commodity', 'bulkCommodity']);
        if ($barCode) {
            $query->where(function ($query) use ($sourceType, $barCode) {
                $query->whereHas('commodity', function ($query) use ($barCode) {
                    $query->where('barCode', 'like', "%$barCode%")->orWhere('SKU', 'like', "%$barCode%");
                })->orWhereHas('bulkCommodity', function ($query) use ($sourceType, $barCode) {
                    $commodities = Commodity::select("SKU")->where('barCode', 'like', "%$barCode%")->get();
                    $query->where('barCode', 'like', "%$barCode%")->orWhere('SKU', 'like', "%$barCode%");
                    if (
                        in_array($sourceType, [
                            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                        ])
                    ) {
                        // 下面这个orWhere, 是为了能查到大转小时，通过小包的 barcode 来查；
                        // 也就是先通过 barcode 查到小包商品，再看哪些任务的大宗商品的sku是与小包商品的sku相同的
                        $query->orWhereIn('SKU', $commodities->pluck('SKU')->toArray());
                    }
                })->orWhereHas('log', function ($query) use ($sourceType, $barCode) {
                    if (
                        in_array($sourceType, [
                            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
                        ])
                    ) {
                        // 对于小转大、大转小 这种有 目标商品的，sku/barcode 还需要查询到目标商品，需要通过 log.meta.new_barCode 这一层关系去查询；
                        $commodities = Commodity::select('barCode')->where('barCode', 'like', "%$barCode%")
                            ->orWhere('SKU', 'like', "%$barCode%")->get();
                        $bulkCommodities = BulkCommodity::select('barCode')->where('barCode', 'like', "%$barCode%")
                            ->orWhere('SKU', 'like', "%$barCode%")->get();
                        $barcodes = array_merge($commodities->pluck('barCode')->toArray(), $bulkCommodities->pluck('barCode')->toArray());
                        $query->whereIn(DB::raw("(meta->>'new_barCode')::text"), $barcodes);
                    } else {
                        // 如果不是筛选筛选大小转换，本 orWhereHas 不应该参与查询，直接返回一个查不到的结果
                        $query->where('id', 0);
                    }
                });
            });
        }
        $pagination = $query->orderByDesc('id')->paginate(request('perPage', 20));
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         * @phpstan-ignore-next-line
         */
        $pagination->append('target_barcode');

        /** @psalm-suppress UndefinedInterfaceMethod */
        $tasks = $pagination->getCollection();
        foreach ($tasks as $task) {
            $task['backlogs'] = $task->backLogsGroupByContainer();
            // 订单补货，返回 item_id 给前端，方便继续处理
            if ($task->source_type == WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER) {
                $orderItem = OrderItem::where(['orderable_id' => $task->source_id, 'commodity_id' => $task->commodity_id])->first();
                $task['item_id'] = $orderItem ? $orderItem->id : null;
            }
        }
        /** @psalm-suppress UndefinedInterfaceMethod */
        $pagination->setCollection($tasks);
        return $this->response($pagination);
    }

    /**
     * 可补货商品列表
     */
    public function canTransferList(CanTransferListRequest $request)
    {
        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var Commodity|BulkCommodity $commodityClass */
        $commodityClass = $isBulk ? BulkCommodity::class : Commodity::class;
        /** @var WarehousesStorage|BulkWarehouseStorage $storageClass */
        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;

        $barCode = $request->input('barCode', null);
        $containerId = $request->input('container_id', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', $commodityClass::currentWarehouse());
        $orderBy = $request->input('orderBy', 'wait_supply_order');
        $orderDir = $request->input('orderDir', 'desc');

        // 接收状态
        $state = $request->input('status', null);

        $commonWhere = [
            'is_full' => false,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK
        ];

        // 必须要密集区有储位, 且密集区的储位的库存没有全部被锁定
        // 这里先得到密集区有货的商品：
        $commodityIdsHasStack = $storageClass::where('warehouse_id', $warehouseId)
            ->whereNotNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNotNull('take_batch_id')
            ->whereNotNull('take_batch_time')
            ->pluck('commodity_id')->toArray();

        // 有进行中的补货的商品，也需要加载出来
        $commodityIdsTransfering = WarehouseStorageTask::where(['warehouse_id' => $warehouseId])
            ->whereIn('source_type', WarehouseStorageTask::transferSource())
            ->where(function ($query) use ($state) {
                if ($state && in_array($state, WarehouseStorageTask::allTaskStatus())) {
                    $query->where('status', $state);
                } else {
                    $query->whereNotIn('status', WarehouseStorageTask::completedStatus());
                }
            })->pluck('commodity_id')->toArray();

        // 提前合并下，现在加入了状态筛选， 后面这里的数据会变动
        $arrayMergeData = array_merge($commodityIdsHasStack, $commodityIdsTransfering);
        // 从这一步开始，就要看下是否进行状态筛选了
        if ($state) {
            if ($state == 'unstart') {
                // 查出来密集区可以补货的储位商品id，那么还要减去已经有任务的商品ID
                $arrayMergeData = array_diff($arrayMergeData, $commodityIdsTransfering);
            } else {
                // 草稿 和 进行中都是要去查任务列表，所以这两个放在一起
                // 更详细的状态筛选，在查询任务的时候会筛选
                $arrayMergeData = array_merge($commodityIdsTransfering, []);
            }
        }

        $joinTable = $isBulk ? 'bulk_outbound_order_delivery_items' : 'order_items';
        $orderSumQuery = $storageClass::query()
            ->whereIn('v2_warehouses_storages.commodity_id', $arrayMergeData)
            ->where($commonWhere)
            ->selectRaw("v2_warehouses_storages.commodity_id, COUNT({$joinTable}.id) AS wait_supply_order")
            ->leftJoin($joinTable, function ($join) use ($joinTable) {
                $join->on("{$joinTable}.commodity_id", '=', 'v2_warehouses_storages.commodity_id')
                    ->where("{$joinTable}.lock_status", OrderItem::SKU_WAIT_SUPPLY);
            })
            ->groupBy('v2_warehouses_storages.commodity_id')->get()->keyBy('commodity_id');

        $query = $storageClass::with('commodity')->where($commonWhere)->whereNotNull('v2_warehouses_storages.commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK);

        $query->whereIn('v2_warehouses_storages.commodity_id', $arrayMergeData);
        if ($barCode) {
            $commodity = $commodityClass::where('SKU', 'like', "$barCode")
                ->orWhere('barCode', 'like', "%$barCode%")
                ->first();
            if ($commodity) {
                $query->where('v2_warehouses_storages.commodity_id', $commodity->id);
            } else {
                return $this->response([]);
            }
        }
        if ($containerId) {
            $query->where('container_id', $containerId);
        }
        $pagination = $query->when($orderBy, function ($query) use ($orderSumQuery, $orderDir, $orderBy) {
            if ($orderBy == 'wait_supply_order') {
                $collection = $orderDir == 'asc' ? $orderSumQuery->sortBy('wait_supply_order') : $orderSumQuery->sortByDesc('wait_supply_order');
                $idsString = $collection->pluck('commodity_id')->implode(',');
                $query->orderByRaw("array_position(ARRAY[$idsString]::bigint[], v2_warehouses_storages.commodity_id)");
            } else {
                $query->orderBy($orderBy, $orderDir);
            }
        })->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $containers = $pagination->getCollection();
        foreach ($containers as $container) {
            $transferTask = WarehouseStorageTask::where(['commodity_id' => $container->commodity_id])
                ->whereIn('source_type', WarehouseStorageTask::transferSource())
                ->where(function ($query) use ($state) {
                    if ($state && in_array($state, WarehouseStorageTask::allTaskStatus())) {
                        $query->where('status', $state);
                    } else {
                        $query->whereNotIn('status', WarehouseStorageTask::completedStatus());
                    }
                })->first();
            $container['transfer_status'] = $transferTask ? $transferTask->status : null;
            $container['wait_supply_order'] = $orderSumQuery[$container->commodity_id]->wait_supply_order ?? 0;
        }
        /** @psalm-suppress UndefinedInterfaceMethod */
        $pagination->setCollection($containers);
        return $this->response($pagination);
    }

    /**
     * 生成订单补货方案
     */
    public function createOutboundTransfer()
    {
        $this->validate(request(), [
            'order_id' => 'required',
            'item_id' => 'required',
        ]);
        $order_id = request('order_id');
        $item_id = request('item_id');

        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var BulkWarehouseStorage|WarehousesStorage $storageClass */
        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;
        /** @var OutboundOrder|BulkOutboundOrder $orderClass */
        $orderClass = $isBulk ? BulkOutboundOrder::class : OutboundOrder::class;
        /** @var OrderItem|BulkOutboundOrderDeliveryItem $itemClass */
        $itemClass = $isBulk ? BulkOutboundOrderDeliveryItem::class : OrderItem::class;
        $sourceType = $isBulk ? WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER : WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER;

        /** @var OutboundOrder|BulkOutboundOrder $order */
        $order = $orderClass::find($order_id);
        /** @var  OrderItem|BulkOutboundOrderDeliveryItem $orderItem */
        $orderItem = $itemClass::find($item_id);
        $commodity = $orderItem->commodity;
        // 先查看有无未完成的任务：
        $task = WarehouseStorageTask::getTaskAndCheckIfMutax($commodity, $sourceType, $order_id);
        if ($task && $task->count == 0) { //如果为0，则取消掉，使得能够重新计算最多能补满多少
            $task->runEvent('cancel');
            $task = null;
        }
        if (!$task) {
            $container = $storageClass::where([
                'warehouse_id' => $order->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
            ])->first();
            // 如果该储位有其他未完成的下架任务，不能发起补货
            if ($container->backlogs()->sum('count') > 0) {
                throw new LogicException($container->backlogTypeAndCountToMsg($commodity->barCode));
            }

            // 最大转移数量，直接补满
            $transferCount = $container->maxcount - $container->getTotalMountedCountAttribute() > 0 ?
                $container->maxcount - $container->getTotalMountedCountAttribute() : 0;
            // 生成补货方案
            $task = WarehouseStorageTask::generate(
                $commodity->id,
                $transferCount,
                $order->warehouse_id,
                $order_id,
                $sourceType,
            );
        }
        $task['backlogs'] = $task->backLogsGroupByContainer();
        $task['commodity'] = $task->commodity;
        return $this->response($task);
    }

    /**
     * 生成手动补货方案
     */
    public function createTransfer()
    {
        $this->validate(request(), [
            'ids' => 'required',
        ]);
        $ids = request('ids', '');

        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var WarehousesStorage|BulkWarehouseStorage $storageClass */
        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;

        /** @var WarehousesStorage|BulkWarehouseStorage[] $containers */
        $containers = $storageClass::whereIn('id', explode(',', $ids))->get();
        $tasks = [];
        \DB::transaction(function () use ($containers, &$tasks, $isBulk) {
            /** @var BulkWarehouseStorage|WarehousesStorage $container */
            foreach ($containers as $container) {
                /** @var Commodity|BulkCommodity $commodity */
                $commodity = $container->commodity;
                // 先查看有无进行中任务：
                $sourceType = $isBulk ? WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER : WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER;
                $task = WarehouseStorageTask::getTaskAndCheckIfMutax($commodity, $sourceType);
                if (!$task) {
                    // 如果该储位有其他未完成的下架任务，不能发起补货
                    if ($container->backlogs()->sum('count') > 0) {
                        /**
                         * @psalm-suppress UndefinedMagicPropertyFetch
                         * @psalm-suppress UndefinedMagicMethod
                         */
                        throw new LogicException($container->backlogTypeAndCountToMsg($commodity->barCode));
                    }

                    // 需要转移的数量 = 需求数量 - 已有数量
                    $transferCount = $container->maxcount - $container->total_mounted_count;
                    $task = WarehouseStorageTask::generate(
                        $container->commodity_id,
                        $transferCount,
                        $container->warehouse_id,
                        $container->id,
                        $sourceType,
                    );
                }
                $task['backlogs'] = $task->backLogsGroupByContainer();
                $task['commodity'] = $task->commodity;
                $tasks[] = $task;
            }
        });
        return $this->response($tasks);
    }

    public function finish()
    {
        $this->validate(request(), [
            'ids' => 'required',
        ]);
        $ids = explode(',', request('ids', ''));
        foreach ($ids as $id) {
            // 原子锁防止并发提交
            Cache::lock("task_finish" . $id, 50)->get(function () use ($id) {
                $task = WarehouseStorageTask::find($id);
                $task->runEvent('finish');
            });
        }
        return $this->response([], "操作成功");
    }

    public function finishBulkCommodity($id, FinishBulkCommodityRequest $request)
    {
        Cache::lock("task_finish" . $id, 50)->get(function () use ($id, $request) {
            DB::transaction(function () use ($id, $request) {
                /** @var WarehouseStorageTask $task */
                $task = WarehouseStorageTask::query()->find($id);
                $task->bulkCommodityShelvesRequest = $request;
                $task->runEvent('finish');
            });
        });

        return $this->response();
    }

    /**
     * 完成小转大任务
     * @param $id
     * @param FinishCommodityRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function finishCommodity($id, FinishCommodityRequest $request)
    {
        Cache::lock("task_finish" . $id, 50)->get(function () use ($id, $request) {
            DB::transaction(function () use ($id, $request) {
                /** @var WarehouseStorageTask $task */
                $task = WarehouseStorageTask::query()->find($id);
                $task->commodityShelvesRequest = $request;
                $task->runEvent('finish');
            });
        });

        return $this->response();
    }

    /**
     * @param $id
     * 取消一个分拣方案
     */
    public function cancel($id)
    {
        $task = WarehouseStorageTask::find($id);
        $task->runEvent('cancel');
        return $this->response([], "取消成功");
    }

//    public function reject($id)
//    {
//        $task = WarehouseStorageTask::find($id);
//        $task->runEvent('reject');
//        return $this->response([], "操作成功");
//    }


    /**
     * @param $id
     * 开始处于 draft 状态的任务
     */
    public function start($id)
    {
        /** @var WarehouseStorageTask $task */
        $task = WarehouseStorageTask::query()->find($id);
        $task->runEvent('start');
        $task['backlogs'] = $task->backLogsGroupByContainer();
        $task['shelves'] = $task->getShelvesData();
        return $this->response($task, "操作成功");
    }


    /**
     * 创建零星下架任务
     */
    public function createScatterdDeduce()
    {
        $this->validate(request(), [
            'commodity_id' => 'required',
            'count' => 'required',
        ]);

        $commodityId = request('commodity_id');
        $warehouseId = request('warehouse_id', Commodity::currentWarehouse());
        $count = request('count');

        /** @var Commodity $commodity */
        $commodity = Commodity::find($commodityId);

        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            'commodity_id' => $commodity->id,
        ])->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        if (!$task) {
            $commodity->canDeduceCount($count, $warehouseId);
            // 生成下架方案
            $task = WarehouseStorageTask::generate(
                $commodityId,
                $count,
                $warehouseId,
                $commodityId, //零星下架，source 就先填充 商品id
                WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            );
            $task['exist'] = false;
        } else {
            $task['exist'] = true;
        }
        $task['backlogs'] = $task->backLogsGroupByContainer();
        return $this->response($task);
    }

    /**
     * @param $id
     */
    public function show($id, ShowRequest $request)
    {
        $task = WarehouseStorageTask::find($id);
        $task['backlogs'] = $task->backLogsGroupByContainer();
        // 生成大转小方案
        $task->startGenerateShelvesData();
        $task['shelves'] = $task->getShelvesData();
        return $this->response($task);
    }


    /**
     * 商品转移，搜索任务
     */
    public function transferSearch(TransferSearchRequest $request)
    {
        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var Commodity|BulkCommodity $commodityClass */
        $commodityClass = $isBulk ? BulkCommodity::class : Commodity::class;

        $barCode = $request->input('barCode');
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', $commodityClass::currentWarehouse());

        $commodity = $commodityClass::where('barCode', $barCode)->first();
        if (!$commodity) {
            $commodityIds = CommoditiesController::getCommodityIdsBeforeSKUOrBarCodeUpdate($barCode);
            if (!empty($commodityIds)) {
                $commodity = $commodityClass::whereIn('id', $commodityIds)->first();
            }
        }

        if (!$commodity) {
            return $this->response([], '查询不到商品', 422);
        }
        $taskQuery = WarehouseStorageTask::query();
        if ($isBulk) {
            $taskQuery->with('bulkCommodity');
        } else {
            $taskQuery->with('commodity');
        }
        // 先查看是否已有任务：
        $sourceType = $isBulk ?
            [WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER] :
            [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER];
        $task = $taskQuery->where([
            'commodity_id' => $commodity->id,
        ])->whereIn('source_type', $sourceType)
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        /** @var BulkWarehouseStorage|WarehousesStorage $storageClass */
        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;
        if ($task) {
            /** @var WarehousesStorage|BulkWarehouseStorage $fromContainer */
            $fromContainer = $storageClass::find($task->log->meta['from_container_id']);
            // 应该要重新推荐储位， 因为之前推荐过的储位可能已经失效了
            $transferType = $isBulk ? WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER : WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER;
            $recommendArea = $task->source_type === $transferType ? $fromContainer->storage_area : ($fromContainer->storage_area == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
            $recommendContainers = $storageClass::getCommodityTransferContainer($commodity->id, $warehouseId, $recommendArea, $fromContainer, $task->source_type);
            $task->updateRecommendContainer($recommendContainers);
            $task['containers'] = $recommendContainers;
            $task['exist'] = true;
            return $this->response($task);
        } else { // 不存在任务，展示储位信息
            $containers = $storageClass::with('commodity')
                ->where('commodity_id', $commodity->id)
                ->where('warehouse_id', $warehouseId)
                ->get()->groupBy('storage_area');
            // 同时有流通区和密集区储位，且流通区储位为空，且发货区域为流通区储位 的情况下，可以改为密集区发货
            $canAreaStack = isset($containers[Warehouse::AREA_RACK]) && isset($containers[Warehouse::AREA_STACK]) &&
                $containers[Warehouse::AREA_RACK]->first()->getTotalMountedCountAttribute() == 0 /** @phpstan-ignore-line */
                && $commodityClass::getOutboundAreaStatic($commodity->id, $warehouseId) == Warehouse::AREA_RACK;
            $data = [
                'container_rack' => isset($containers[Warehouse::AREA_RACK]) ? $containers[Warehouse::AREA_RACK]->first() : null,
                'container_stack' => isset($containers[Warehouse::AREA_STACK]) ? $containers[Warehouse::AREA_STACK] : null,
                'exist' => false,
                'can_area_stack' => $canAreaStack//是否能改为密集区发货
            ];
            return $this->response($data);
        }
    }

    /**
     * 商品转移
     */
    public function createCommodityTransfer()
    {
        $this->validate(request(), [
            'commodity_id' => 'required',
            'storage_area' => 'required',
            'container_id' => 'required', // 储位号
            'source_type' => 'required',
        ]);

        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var Commodity|BulkCommodity $commodityClass */
        $commodityClass = $isBulk ? BulkCommodity::class : Commodity::class;

        $commodityId = request('commodity_id');
        $storageArea = request('storage_area');
        $warehouseId = request('warehouse_id', $commodityClass::currentWarehouse());
        $containerId = request('container_id'); // 储位号
        $sourceType = request('source_type');
        $count = request('count'); // 跨区域转移，需要数量

        /** @var BulkWarehouseStorage|WarehousesStorage $storageClass */
        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;
        $crossSourceType = $isBulk ? WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER : WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER;
        $transferSourceType = $isBulk ? WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER : WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER;
        if ($sourceType == $crossSourceType && !$count) {
            return $this->response([], '跨区域转移需要填写数量', 422);
        }
        if ($sourceType == WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER) {
            return $this->response([], '大宗产品不能跨区域转移', 422);
        }

        $lock = $commodityClass::banByCommodityId($commodityId, 'createCommodityTransfer');

        $fromContainer = $storageClass::where([
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
            'container_id' => $containerId,
        ])->first();

        if ($fromContainer->commodity_id != $commodityId) {
            /** @var Commodity|BulkCommodity $commodity */
            $commodity = $commodityClass::find($commodityId);
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedRefresh');
            throw new LogicException("源储位 {$fromContainer->container_id} 已不被 {$commodity->barCode} 占据，请刷新页面获得最新数据");
        }

        //推荐的储位，如果是跨区域转移，需要推荐另一个区域的
        $recommendArea = $sourceType == $transferSourceType ? $storageArea : ($storageArea == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
        ])->whereIn('source_type', [$transferSourceType, $crossSourceType])
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        // 如果已有任务，但和当前类型不一样，提示先完成之前的任务；
        if ($task && $task->source_type != $sourceType) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException("商品：{$task->commodity->barCode},已有" . WarehousesStorageCommoditiesBacklog::sourceToName($task->source_type) . "任务，请先完成或取消该任务");
        }

        // 跨区域转移，需要先完成前一个转移任务
        if (
            $task && $sourceType == $crossSourceType &&
            $task->log->meta['from_container_id'] != $fromContainer->id
        ) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException("商品：{$task->commodity->barCode} 有商品转移待办任务，请完成后再操作");
        }

        try {
            if (!$task) {
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                $task = WarehouseStorageTask::commodityTransferGenerate($commodityId, $warehouseId, $recommendContainers, $fromContainer, $sourceType, $count);
                $task['exist'] = false;
            } else {
                // 应该要重新推荐储位， 因为之前推荐过的储位可能已经失效了
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                // 也许是转另一个储位，这里要更新
                $task->log->update([
                    'meta' => [
                        'from_container_id' => $fromContainer->id,
                    ],
                ]);

                $task->updateRecommendContainer($recommendContainers);
                $task['containers'] = $recommendContainers;
                $task['exist'] = true;
            }
            return $this->response($task);
        } catch (\Exception $e) {
            throw $e;
        } finally {
            // 释放锁
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransfer');
        }
    }

    public function finishTransfer()
    {
        $this->validate(request(), [
            'id' => 'required',
            'container_id' => 'required', //转入的储位号
            'storage_area' => 'required',
        ]);

        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var Commodity|BulkCommodity $commodityClass */
        $commodityClass = $isBulk ? BulkCommodity::class : Commodity::class;

        $id = request('id');
        $containerId = request('container_id');
        $storageArea = request('storage_area');
        $warehouseId = request('warehouse_id', $commodityClass::currentWarehouse());
        $orderArea = request('order_area', null);

        $storageClass = $isBulk ? BulkWarehouseStorage::class : WarehousesStorage::class;
        /** @var BulkWarehouseStorage|WarehousesStorage|null $targetContainer */
        $targetContainer = $storageClass::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->where([
                'container_id' => $containerId,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId
            ])->first(); //目标储位

        if (!$targetContainer) {
            throw new LogicException("{$storageArea}的储位{$containerId}不存在");
        }
        // 大宗历史储位，不允许转入
        if ($isBulk && $targetContainer->allow_type == BulkWarehouseStorage::ALLOW_TYPE_OUTBOUND) {
            throw new LogicException("{$storageArea}的储位{$containerId}为历史储位，不允许转入");
        }
        $task = WarehouseStorageTask::find($id);
        $task->finishCommodityTransfer($targetContainer, $orderArea);
        return $this->response([], '操作成功');
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $area
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 修改发货区域
     * 先注释掉，后面再调试、测试
     * 当前提供流通区 改 密集区
     * 需要：
     * - 进行严格的校验，看是否能修改为 密集区发货
     * - 确保修改发货区域时，没有进行中的转移、下架任务
     * - **修改过后，需要考虑未锁库存订单，是否能锁定库存了**
     * - 修改过后，流通区储位要释放
     * - 要考虑上线时为这个新增接口增加权限
     */
//    public function updateOutboundArea()
//    {
//        $this->validate(request(), [
//            'commodity_id' => 'required',
//            'storage_area' => 'required',
//            'order_area' => 'required',
//        ]);
//        $commodityId = request('commodity_id');
//        $warehouseId = request('warehouse_id', Commodity::currentWarehouse());
//        $area = request('order_area');
//
//        $lock = Commodity::banByCommodityId($commodityId);
//        $currentArea = Commodity::getOutboundAreaStatic($commodityId, $warehouseId);
//        if ($currentArea == $area) {
//            return $this->response([], '当前发货区域已经是' . $area);
//        }
//        $containers = WarehousesStorage::with('commodity')
//                ->where('commodity_id', $commodityId)
//                ->where('warehouse_id', $warehouseId)
//                ->get()->groupBy('storage_area');
//        // 改为密集区
//        if ($area == Warehouse::AREA_STACK) {
//            if (!isset($containers[Warehouse::AREA_STACK])) {
//                return $this->response([], '该商品并没有占据密集区储位，不能改为密集区发货', 422);
//            }
//            if (!isset($containers[Warehouse::AREA_RACK])) {
//                return $this->response([], '该商品并没有占据流通区储位，不能改为密集区发货', 422);
//            }
//            if ($containers[Warehouse::AREA_RACK]->first()->getTotalMountedCountAttribute() > 0) {
//                return $this->response([], '该商品在流通区储位有库存，不能改为密集区发货', 422);
//            }
//            Commodity::updateOutboundAreaStatic($commodityId, $warehouseId, $area);
//        }
//        $lock->forceRelease();
//        return $this->response([], '操作成功');
//    }
}
