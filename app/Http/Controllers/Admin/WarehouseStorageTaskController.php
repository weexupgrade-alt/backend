<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\WarehouseStorageTask\CancelRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\CanTransferListRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\CreateAppointBatchScatterdDeduceReuqest;
use App\Http\Requests\Admin\WarehouseStorageTask\CreateCommodityTransferRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\CreateOutboundTransferRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\CreateScatterdDeduceReuqest;
use App\Http\Requests\Admin\WarehouseStorageTask\CreateTransferRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishBulkCommodityRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishCommodityRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishTransferRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\IndexRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\ShowRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\StartRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\TransferSearchRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Rules\IntegerArray;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WarehouseStorageTaskController extends BaseController
{
    public function index(IndexRequest $request)
    {
        // 进行参数验证
        Validator::make(
            $request->all(),
            [
                'queryUserIds' => [
                    'nullable',
                    new IntegerArray("queryUserIds", 80000, 90000)
                ],
                'queryDateRange' => [
                    'nullable',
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
        $removeTime = false;
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();
        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('warehouse-entries.index.time-range-exceeded'));
            }
        }
        $query = WarehouseStorageTask::query();
        if ($sourceType) {
            if (($newSourceType = WarehouseStorageTask::getCombineAfterSourceType($sourceType)) && !empty($newSourceType)) {
                $query->whereIn('source_type', $newSourceType);
            } else {
                $query->where('source_type', $sourceType);
            }
        }
        if ($queryUserIds) {
            $query->whereHas('commodity', function ($query) use ($queryUserIds) {
                $query->whereIn('user_id', explode(',', $queryUserIds));
            });
        }
        if ($status) {
            $query->where('status', $status);
        }
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }
        if (in_array($sourceType, WarehouseStorageTask::putAwayCommoditySource())) {
            $query->with(['commodity', 'bulkCommodity']);
        } else {
            $query->with('commodity');
        }
        if ($barCode) {
            $removeTime = true;
            $query->where(function ($query) use ($sourceType, $barCode) {
                $query->whereHas('commodity', function ($query) use ($barCode) {
                    $query->where('barCode', 'like', "%$barCode%")->orWhere('SKU', 'like', "%$barCode%");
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
                        $barcodes = $commodities->pluck('barCode')->toArray();
                        $query->whereIn(DB::raw("(meta->>'new_barCode')::text"), $barcodes);
                    } else {
                        // 如果不是筛选筛选大小转换，本 orWhereHas 不应该参与查询，直接返回一个查不到的结果
                        $query->where('id', 0);
                    }
                });
            });
        }
        if (!$removeTime) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }
        $pagination = $query->orderByDesc('id')->paginate(request('perPage', 20));
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         * @phpstan-ignore-next-line
         * 小转大、大转小时，需要获得目标条码
         */
        $pagination->append('target_barcode');

        /** @psalm-suppress UndefinedInterfaceMethod */
        $tasks = $pagination->getCollection();
        foreach ($tasks as $task) {
            $task['backlogs'] = $task->backLogsGroupByContainer();
            // 订单补货，返回 item_id 给前端，方便继续处理
            if (
                in_array($task->source_type, [
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER
                ])
            ) {
                $order = OutboundOrder::withTrashed()->find($task->source_id);
                $orderItem = OrderItem::where(['orderable_id' => $task->source_id, 'commodity_id' => $task->commodity_id])->first();
                $task['item_id'] = $orderItem ? $orderItem->id : null;
            }
        }
        /** @psalm-suppress UndefinedInterfaceMethod */
        $pagination->setCollection($tasks);
        return $this->response($pagination);
    }

    /**
     * @deprecated
     * 可补货商品列表
     */
    public function canTransferList(CanTransferListRequest $request)
    {
        Helper::deprecatedLog("canTransferList");

        // @codingStandardsIgnoreLine
        throw new \LogicException("该功能已弃用");

        /** @var Commodity $commodityClass */
//        $commodityClass = Commodity::class;
//        /** @var WarehouseStorage $storageClass */
//        $storageClass = WarehouseStorage::class;
//
//        $barCode = $request->input('barCode', null);
//        $containerId = $request->input('container_id', null);
//        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', $commodityClass::currentWarehouse());
//        $orderBy = $request->input('orderBy', 'wait_supply_order');
//        $orderDir = $request->input('orderDir', 'desc');
//
//        // 接收状态
//        $state = $request->input('status', null);
//
//        $commonWhere = [
//            'is_full' => false,
//            'warehouse_id' => $warehouseId,
//            'storage_area' => Warehouse::AREA_RACK
//        ];
//
//        // 必须要密集区有储位, 且密集区的储位的库存没有全部被锁定
//        // 这里先得到密集区有货的商品：
//        $commodityIdsHasStack = $storageClass::where('warehouse_id', $warehouseId)
//            ->whereNotNull('commodity_id')
//            ->where('storage_area', Warehouse::AREA_STACK)
//            ->whereNotNull('take_batch_id')
//            ->whereNotNull('take_batch_time')
//            ->pluck('commodity_id')->toArray();
//
//        // 有进行中的补货的商品，也需要加载出来
//        $commodityIdsTransfering = WarehouseStorageTask::where(['warehouse_id' => $warehouseId])
//            ->whereIn('source_type', WarehouseStorageTask::transferSource())
//            ->where(function ($query) use ($state) {
//                if ($state && in_array($state, WarehouseStorageTask::allTaskStatus())) {
//                    $query->where('status', $state);
//                } else {
//                    $query->whereNotIn('status', WarehouseStorageTask::completedStatus());
//                }
//            })->pluck('commodity_id')->toArray();
//
//        // 提前合并下，现在加入了状态筛选， 后面这里的数据会变动
//        $arrayMergeData = array_merge($commodityIdsHasStack, $commodityIdsTransfering);
//        // 从这一步开始，就要看下是否进行状态筛选了
//        if ($state) {
//            if ($state == 'unstart') {
//                // 查出来密集区可以补货的储位商品id，那么还要减去已经有任务的商品ID
//                $arrayMergeData = array_diff($arrayMergeData, $commodityIdsTransfering);
//            } else {
//                // 草稿 和 进行中都是要去查任务列表，所以这两个放在一起
//                // 更详细的状态筛选，在查询任务的时候会筛选
//                $arrayMergeData = array_merge($commodityIdsTransfering, []);
//            }
//        }
//
//        $orderItemJoinTable = 'order_items';
//        $storageTable = (new WarehouseStorage())->getTable();
//        $orderSumQuery = $storageClass::query()
//            ->whereIn("{$storageTable}.commodity_id", $arrayMergeData)
//            ->where($commonWhere)
//            ->selectRaw("{$storageTable}.commodity_id, (COUNT({$orderItemJoinTable}.id)) AS wait_supply_order")
//            ->leftJoin($orderItemJoinTable, function ($join) use ($orderItemJoinTable, $storageTable) {
//                $join->on("{$orderItemJoinTable}.commodity_id", '=', "{$storageTable}.commodity_id")
//                    ->where("{$orderItemJoinTable}.lock_status", OrderItem::SKU_WAIT_SUPPLY)
//                    ->whereNull("{$orderItemJoinTable}.deleted_at");
//            })
//            ->groupBy("{$storageTable}.commodity_id")->get()->keyBy('commodity_id');
//
//        $query = $storageClass::with('commodity')->where($commonWhere)->whereNotNull("{$storageTable}.commodity_id")
//            ->where('storage_area', Warehouse::AREA_RACK);
//
//        $query->whereIn("{$storageTable}.commodity_id", $arrayMergeData);
//        if ($barCode) {
//            $commodity = $commodityClass::where('SKU', 'like', "$barCode")
//                ->orWhere('barCode', 'like', "%$barCode%")
//                ->first();
//            if ($commodity) {
//                $query->where("{$storageTable}.commodity_id", $commodity->id);
//            } else {
//                return $this->response([]);
//            }
//        }
//        if ($containerId) {
//            $query->where('container_id', $containerId);
//        }
//        $pagination = $query->when($orderBy, function ($query) use ($orderSumQuery, $orderDir, $orderBy, $storageTable) {
//            if ($orderBy == 'wait_supply_order') {
//                $collection = $orderDir == 'asc' ? $orderSumQuery->sortBy('wait_supply_order') : $orderSumQuery->sortByDesc('wait_supply_order');
//                $idsString = $collection->pluck('commodity_id')->implode(',');
//                $query->orderByRaw("array_position(ARRAY[$idsString]::bigint[], {$storageTable}.commodity_id)");
//            } else {
//                $query->orderBy($orderBy, $orderDir);
//            }
//        })->paginate(request('perPage', 20));
//
//        /** @psalm-suppress UndefinedInterfaceMethod */
//        $containers = $pagination->getCollection();
//        foreach ($containers as $container) {
//            $transferTask = WarehouseStorageTask::where(['commodity_id' => $container->commodity_id])
//                ->whereIn('source_type', WarehouseStorageTask::transferSource())
//                ->where(function ($query) use ($state) {
//                    if ($state && in_array($state, WarehouseStorageTask::allTaskStatus())) {
//                        $query->where('status', $state);
//                    } else {
//                        $query->whereNotIn('status', WarehouseStorageTask::completedStatus());
//                    }
//                })->first();
//            $container['transfer_status'] = $transferTask ? $transferTask->status : null;
//            $container['wait_supply_order'] = $orderSumQuery[$container->commodity_id]->wait_supply_order ?? 0;
//        }
//        /** @psalm-suppress UndefinedInterfaceMethod */
//        $pagination->setCollection($containers);
//        return $this->response($pagination);
    }

    /**
     * 生成订单补货方案
     */
    public function createOutboundTransfer(CreateOutboundTransferRequest $request)
    {
        $order_id = $request->input('order_id');
        $item_id = $request->input('item_id');

        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;
        /** @var OutboundOrder $orderClass */
        $orderClass = OutboundOrder::class;
        /** @var OutboundOrder $order */
        $order = $orderClass::withTrashed()->find($order_id);
        /** @var OrderItem $itemClass */
        $itemClass = OrderItem::class;
        $sourceType = WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER;

        /** @var  OrderItem $orderItem */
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
                $message = $container->backlogTypeAndCountToMsg($commodity->barCode);
                throw new LogicException(Helper::trans('warehouse-storage-task.common.backlog-exists', ['message' => $message]));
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
    public function createTransfer(CreateTransferRequest $request)
    {
        $ids = $request->input('ids', '');

        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;

        /** @var WarehouseStorage[] $containers */
        $containers = $storageClass::whereIn('id', explode(',', $ids))->get();
        $tasks = [];
        \DB::transaction(function () use ($containers, &$tasks) {
            /** @var WarehouseStorage $container */
            foreach ($containers as $container) {
                /** @var Commodity $commodity */
                $commodity = $container->commodity;
                // 先查看有无进行中任务：
                $sourceType = WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER;
                $task = WarehouseStorageTask::getTaskAndCheckIfMutax($commodity, $sourceType);
                if (!$task) {
                    // 如果该储位有其他未完成的下架任务，不能发起补货
                    if ($container->backlogs()->sum('count') > 0) {
                        /**
                         * @psalm-suppress UndefinedMagicPropertyFetch
                         * @psalm-suppress UndefinedMagicMethod
                         */
                        $message = $container->backlogTypeAndCountToMsg($commodity->barCode);
                        throw new LogicException(Helper::trans('warehouse-storage-task.common.backlog-exists', ['message' => $message]));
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

    public function finish(FinishRequest $request)
    {
        $ids = explode(',', $request->input('ids', ''));
        foreach ($ids as $id) {
            // 原子锁防止并发提交
            Cache::lock("task_finish" . $id, 50)->get(function () use ($id) {
                $task = WarehouseStorageTask::find($id);
                $task->runEvent('finish');
            });
        }
        return $this->response([], Helper::trans('warehouse-storage-task.finish.success'));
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
     * 取消一个库内任务
     */
    public function cancel($id, CancelRequest $request)
    {
        $task = WarehouseStorageTask::find($id);
        $task->runEvent('cancel');
        return $this->response([], Helper::trans('warehouse-storage-task.cancel.success'));
    }

    /**
     * @param $id
     * 开始处于 draft 状态的任务
     */
    public function start($id, StartRequest $request)
    {
        /** @var WarehouseStorageTask $task */
        $task = WarehouseStorageTask::query()->find($id);
        $task->runEvent('start');
        $task['backlogs'] = $task->backLogsGroupByContainer();
        $task['shelves'] = $task->getShelvesData();
        return $this->response($task, Helper::trans('warehouse-storage-task.start.success'));
    }


    /**
     * 创建零星下架任务
     */
    public function createScatterdDeduce(CreateScatterdDeduceReuqest $request)
    {
        $commodityId = $request->input('commodity_id');
        $warehouseId = $request->input('warehouse_id', Commodity::currentWarehouse());
        $count = $request->input('count');

        $entryId = $request->input('entry_id', null);
        $boxId = $request->input('box_id', null);
        $isPreprocess = $request->input('is_preprocess', null);

        // 这里要看下指定头程箱子上架的情况下，数据是否正确
        // @codingStandardsIgnoreStart
        if ($isPreprocess) {
            $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
            if (!$inbound) {
                throw new LogicException('指定下架的入库单不存在');
            }
            if ($inbound->state != InboundOrder::STATE_ON_SHELVES) {
                throw new LogicException('指定下架的入库单还没有进行过上架');
            }
            if ($inbound->entry_type != InboundOrder::TYPE_EXPRESS || $inbound->is_transport) {
                throw new LogicException('只有快递类型头程单可以进行入库单零星下架');
            }
            $box = $inbound->boxes()->where('boxId', $boxId)->first();
            if (!$box) {
                throw new LogicException('指定下架的入库单箱子不存在');
            }
            if (
                !in_array($box->state, [
                    InboundOrderBox::STATE_CHECKED,
                    InboundOrderBox::STATE_STOCKTAKE,
                    InboundOrderBox::STATE_RECEIVED,
                ])
            ) {
                throw new LogicException('指定的入库单箱子状态不正确，请先完成入库单签收操作');
            }
            // 判读一下， 本次需要上架的产品，是否在头程箱子中
            $boxItemCommodity = $box->items()->where('commodity_id', $commodityId)->first();
            if (!$boxItemCommodity) {
                throw new LogicException('本次下架的产品，不在指定的头程箱子中');
            }
            if ($boxItemCommodity->mounted_count < $count || $boxItemCommodity->real_count < $count) {
                throw new LogicException('本次下架的数量，超出了头程箱子中该商品已经上架的数量');
            }
        }
        // @codingStandardsIgnoreEnd

        /** @var Commodity $commodity */
        $commodity = Commodity::find($commodityId);

        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            'commodity_id' => $commodity->id,
        ])->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        if (!$task) {
            // 由于将 零星下架的任务运行挪出来了，所以在这里做一层事务
            DB::transaction(function () use (
                $commodity,
                $commodityId,
                $count,
                $warehouseId,
                $entryId,
                $boxId,
                $isPreprocess,
                &$task
            ) {
                $commodity->canDeduceCount($count, $warehouseId);
                // 生成下架方案
                $task = WarehouseStorageTask::generate(
                    $commodityId,
                    $count,
                    $warehouseId,
                    $commodityId, //零星下架，source 就先填充 商品id
                    WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
                    false
                );

                // 如果是预处理零星下架， 一些信息需要储存起来
                if ($isPreprocess) {
                    $task->log()->create([
                        'meta' => [
                            'entry_id' => $entryId,
                            'box_id' => $boxId,
                            'is_preprocess' => $isPreprocess,
                        ],
                    ]);
                }
                $task->runEvent('start');
                $task['exist'] = false;
            });
        } else {
            $task['exist'] = true;
        }
        $task['backlogs'] = $task->backLogsGroupByContainer();
        return $this->response($task);
    }


    /**
     * 创建指定批次零星下架任务
     */
    public function createAppointBatchScatterdDeduce(CreateAppointBatchScatterdDeduceReuqest $request)
    {
        $commodityId = $request->input('commodity_id');
        $batchIds = $request->input('batchIds');
        $warehouseId = $request->input('warehouse_id', Commodity::currentWarehouse());

        // 查询需要下架的批次，拿取到要下架的产品数量
        $batchs = WarehouseStorageBoxCommodity::query()
            ->whereIn('id', $batchIds)
            ->get();

        $count = 0;
        // 验证下批次信息，是否有不属于此产品以及仓库的
        $batchs->each(function ($batch) use ($commodityId, $warehouseId, &$count) {
            // 累加一下总数量
            $count += $batch->mounted_count;
            if ($batch->commodity_id != $commodityId) {
                throw new LogicException(
                    Helper::trans(
                        'warehouse-storage-task.create-appoint-batch-scatterd-deduce.batch-not-belong-to-commodity'
                    )
                );
            }
            if ($batch->warehouse_id != $warehouseId) {
                throw new LogicException(
                    Helper::trans(
                        'warehouse-storage-task.create-appoint-batch-scatterd-deduce.batch-not-belong-to-warehouse'
                    )
                );
            }
        });

        /** @var Commodity $commodity */
        $commodity = Commodity::find($commodityId);

        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            'commodity_id' => $commodity->id,
        ])->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        if (!$task) {
            // 由于将 零星下架的任务运行挪出来了，所以在这里做一层事务
            DB::transaction(function () use (
                $batchIds,
                $commodity,
                $commodityId,
                $count,
                $warehouseId,
                &$task
            ) {
                $commodity->canDeduceCount($count, $warehouseId);
                // 生成下架方案
                $task = WarehouseStorageTask::generate(
                    $commodityId,
                    $count,
                    $warehouseId,
                    $commodityId, //零星下架，source 就先填充 商品id
                    WarehouseStorageTask::SOURCE_APPOINT_BATCH_SCATTERED_PUT_AWAY,
                    false
                );

                // 一些信息需要储存起来
                $task->log()->create([
                    'meta' => [
                        'batchIds' => $batchIds,
                    ],
                ]);
                $task->runEvent('start');
                $task['exist'] = false;
            });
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
        /** @var Commodity $commodityClass */
        $commodityClass = Commodity::class;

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
            return $this->response([], Helper::trans('warehouse-storage-task.transfer-search.commodity-not-found'), 422);
        }
        $taskQuery = WarehouseStorageTask::query();
        $taskQuery->with('commodity');
        // 先查看是否已有任务：
        $sourceType = [
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
            WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER
        ];
        $task = $taskQuery->where([
            'commodity_id' => $commodity->id,
        ])->whereIn('source_type', $sourceType)
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;
        if ($task) {
            /** @var WarehouseStorage $fromContainer */
            $fromContainer = $storageClass::find($task->log->meta['from_container_id']);
            // 应该要重新推荐储位， 因为之前推荐过的储位可能已经失效了
            $transferType = [
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            ];
            $recommendArea = in_array($task->source_type, $transferType) ? $fromContainer->storage_area : ($fromContainer->storage_area == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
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
    public function createCommodityTransfer(CreateCommodityTransferRequest $request)
    {
        /** @var Commodity $commodityClass */
        $commodityClass = Commodity::class;

        $commodityId = $request->input('commodity_id');
        $storageArea = $request->input('storage_area');
        $warehouseId = $request->input('warehouse_id', $commodityClass::currentWarehouse());
        $containerId = $request->input('container_id'); // 储位号
        $sourceType = $request->input('source_type');
        $count = $request->input('count'); // 跨区域转移，需要数量

        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;
        $crossSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER];
        $transferSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER];
        if (in_array($sourceType, $crossSourceType) && !$count) {
            return $this->response([], Helper::trans('warehouse-storage-task.create-commodity-transfer.count-required'), 422);
        }

        $lock = $commodityClass::banByCommodityId($commodityId, 'createCommodityTransfer');

        $fromContainer = $storageClass::where([
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
            'container_id' => $containerId,
        ])->first();

        $commodity = $commodityClass::find($commodityId);

        // 如果该储位有其他未完成的下架任务，不能发起转移
        if ($fromContainer->backlogs()->sum('count') > 0) {
            $message = $fromContainer->backlogTypeAndCountToMsg($commodity->barCode);
            throw new LogicException(Helper::trans('warehouse-storage-task.common.backlog-exists', ['message' => $message]));
        }

        if ($fromContainer->is_transport) {
            throw new LogicException(Helper::trans('warehouse-storage-task.create-commodity-transfer.cannot-transfer-from-transport'));
        }

        if ($fromContainer->commodity_id != $commodityId) {
            /** @var Commodity $commodity */

            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedRefresh');
            throw new LogicException(Helper::trans('warehouse-storage-task.create-commodity-transfer.container-not-occupied', [
                'container_id' => $fromContainer->container_id,
                'barcode' => $commodity->barCode
            ]));
        }

        //推荐的储位，如果是跨区域转移，需要推荐另一个区域的
        $recommendArea = in_array($sourceType, $transferSourceType) ? $storageArea : ($storageArea == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
        ])->whereIn('source_type', array_merge($transferSourceType, $crossSourceType))
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        // 如果已有任务，但和当前类型不一样，提示先完成之前的任务；
        if ($task && $task->source_type != $sourceType) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('warehouse-storage-task.create-commodity-transfer.existing-task', [
                'barcode' => $task->commodity->barCode,
                'task_type' => WarehouseStorageCommodityBacklog::sourceToName($task->source_type)
            ]));
        }

        // 跨区域转移，需要先完成前一个转移任务
        if (
            $task && in_array($sourceType, $crossSourceType) &&
            $task->log->meta['from_container_id'] != $fromContainer->id
        ) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('warehouse-storage-task.create-commodity-transfer.pending-task', [
                'barcode' => $task->commodity->barCode
            ]));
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
                        'from_storage_area' => $fromContainer->storage_area,
                        'from_container_container_id' => $fromContainer->container_id,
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

    public function finishTransfer(FinishTransferRequest $request)
    {
        /** @var Commodity $commodityClass */
        $commodityClass = Commodity::class;

        $id = $request->input('id');
        $containerId = $request->input('container_id'); //转入的储位号
        $storageArea = $request->input('storage_area');
        $warehouseId = $request->input('warehouse_id', $commodityClass::currentWarehouse());
        $orderArea = $request->input('order_area', null);

        $storageClass = WarehouseStorage::class;
        /** @var WarehouseStorage|null $targetContainer */
        $targetContainer = $storageClass::query()
            ->where([
                'container_id' => $containerId,
                'storage_area' => $storageArea,
                'warehouse_id' => $warehouseId
            ])->first(); //目标储位

        if (!$targetContainer) {
            throw new LogicException(Helper::trans('warehouse-storage-task.finish-transfer.container-not-exist', [
                'storage_area' => $storageArea,
                'container_id' => $containerId
            ]));
        }

        if ($targetContainer->is_transport) {
            throw new LogicException(Helper::trans('warehouse-storage-task.finish-transfer.cannot-transfer-to-transport'));
        }
        // 大宗的原有历史储位，不允许转入
        if ($targetContainer->allow_type == WarehouseStorage::ALLOW_TYPE_OUTBOUND) {
            throw new LogicException(Helper::trans('warehouse-storage-task.finish-transfer.historical-container', [
                'storage_area' => $storageArea,
                'container_id' => $containerId
            ]));
        }
        $task = WarehouseStorageTask::find($id);
        $task->finishCommodityTransfer($targetContainer, $orderArea);
        return $this->response([], Helper::trans('warehouse-storage-task.finish.success'));
    }
}
