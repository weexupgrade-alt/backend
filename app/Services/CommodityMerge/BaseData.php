<?php

namespace App\Services\CommodityMerge;

use App\BulkOutboundOrder;
use App\Commodity;
use App\InboundOrder;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;

/**
 * @description 此处存放需要用的到不怎么经常变动的基础数据
 *  查询以下业务是否使用到了此产品
 *  1. 大宗小包头程已确认 -> 已完成 之间状态的订单涉及到需要处理的产品id
 *  2. 大宗小包所有类型出库单 已确定 -> 已完成（已出库）之间状态的订单涉及到需要处理的产品id
 *  3. 大转小、小转大已经创建任务但是还未完成的任务 涉及到需要处理的产品id
 *  4. 同区转移、跨区转移已经创建任务但是还未完成的任务 涉及到需要处理的产品id
 *  5. 流通区补货 已发起还未完成的任务 涉及到需要处理的产品id
 *  6. 大宗退仓订单 已确认 -> 清点完成（已上架）之间状态的订单涉及到需要处理的产品id
 *  7. 小包退件订单 已确认 -> 已完成 之间状态的订单涉及到需要处理的产品id
 *  8. 异常货物等待处理状态，异常货物涉及到需要处理的产品id
 */
class BaseData
{
    public const MODEL_WAREHOUSE_ENTRY = 'warehouse-entry';
    public const MODEL_BULK_WAREHOUSE_ENTRY = 'bulk-warehouse-entry';
    public const MODEL_OUTBOUND = 'outbound';
    public const MODEL_BULK_OUTBOUND = 'bulk-outbound';
    public const MODEL_TASK = 'task';
    public const MODEL_RETURN_PLAN_ORDER = 'return-plan-order';
    public const MODEL_RETURN_ORDER = 'return-order';
    public const MODEL_RETURN_PLAN_ENTRY_ERRORS = 'return-plan-entry-errors';

    // 产品开始进行合并时，加一个锁，此锁表明此产品不能进行业务
    public const COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID = 'commodity-merge-lock-%s';

    /**
     * 主要用于标识
     * @return array
     */
    public static function getModelList()
    {
        return [
            InboundOrder::class => self::MODEL_WAREHOUSE_ENTRY, // 小包头程
//            InboundOrder::class => self::MODEL_BULK_WAREHOUSE_ENTRY, // 大宗头程
            OutboundOrder::class => self::MODEL_OUTBOUND, // 小包出库单
            BulkOutboundOrder::class => self::MODEL_BULK_OUTBOUND, // 大宗出库单
            WarehouseStorageTask::class => self::MODEL_TASK, // 任务
            ReturnPlanEntry::class => self::MODEL_RETURN_PLAN_ORDER, // 大宗退仓订单
            ReturnOrder::class => self::MODEL_RETURN_ORDER, // 小包退件订单
            ReturnPlanEntryError::class => self::MODEL_RETURN_PLAN_ENTRY_ERRORS, // 异常货物等待处理状态
        ];
    }

    /**
     * 验证一些数据的合法性
     * @param array $modelList
     * @return void
     * @throws \Exception
     */
    public static function validateModelList(array $modelList)
    {
        foreach ($modelList as $modelName) {
            if (!in_array($modelName, self::getModelList())) {
                throw new \Exception('传入标识：' . $modelName . '；不合法');
            }
        }
    }

    /**
     * 同步查询
     */
    public static function queryData(array $modelList, $commodityId)
    {
        self::validateModelList($modelList);
        $result = [];
        foreach ($modelList as $modelName) {
            $result[$modelName] = self::baseModelQuery($commodityId)[$modelName]['func']();
        }
        return $result;
    }

    /**
     * 获取对应模型的查询条件以及条件判断
     */
    public static function baseModelQuery($commodityId)
    {
        return [
            // 小包头程
            self::MODEL_WAREHOUSE_ENTRY => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包头程单， 产品是否被业务占用
                    InboundOrder::query()
                        ->with('items')
                        ->whereNotIn('state', [InboundOrder::SHOW_STATE_DELETED])
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($entrys) use (&$result, $commodityId) {
                            foreach ($entrys as $entry) {
                                // 小包头程单这里比较特殊，小包头程单有完成状态，但是首次上架之后就算完成，要查看对应产品是否满足计划数量(此处逻辑不严谨，需要修改)
                                // @phpstan-ignore-next-line
                                if ($entry->state != InboundOrder::STATE_ON_SHELVES) {
                                    $result[] = [
                                        'modelName' => self::MODEL_WAREHOUSE_ENTRY,
                                        'modelId' => $entry->id,
                                        'state' => $entry->state,
                                        'createdAt' => $entry->created_at,
                                    ];
                                } else {
                                    // 这时候状态就是 已上架的状态，查看对应产品的上架数量是否和已上架一致
                                    $commodityItem = $entry->items->filter(function ($item) use ($commodityId) {
                                        return $item->commodity_id == $commodityId;
                                    });
                                    if ($commodityItem->sum('real_count') < ($commodityItem->sum('count') * 0.8)) {
                                        // 计划数量和上架数量不一致，这种情况也记录下来
                                        $result[] = [
                                            'modelName' => self::MODEL_WAREHOUSE_ENTRY,
                                            'modelId' => $entry->id,
                                            'state' => $entry->state,
                                            'createdAt' => $entry->created_at,
                                        ];
                                    }
                                }
                            }
                        });
//                        ->each(function ($entry) use (&$result, $commodityId) {
//                        });
                    return $result;
                }
            ],
            self::MODEL_OUTBOUND => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包出库单， 产品是否被业务占用
                    OutboundOrder::query()
                        ->whereNotIn('state', [OutboundOrder::STATE_FINISHED])
//                        ->where('created_at', '>=', '2024-03-01 00:00:00')
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($orders) use (&$result) {
                            foreach ($orders as $order) {
                                $result[] = [
                                    'modelName' => self::MODEL_OUTBOUND,
                                    'modelId' => $order->id,
                                    'state' => $order->state,
                                    'createdAt' => $order->created_at,
                                ];
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_BULK_OUTBOUND => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询大宗出库单， 产品是否被业务占用
                    BulkOutboundOrder::query()
                        ->whereNotIn('state', [BulkOutboundOrder::STATE_FINISHED])
//                        ->where('created_at', '>=', '2024-03-01 00:00:00')
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($orders) use (&$result) {
                            foreach ($orders as $order) {
                                $result[] = [
                                    'modelName' => self::MODEL_BULK_OUTBOUND,
                                    'modelId' => $order->id,
                                    'state' => $order->state,
                                    'createdAt' => $order->created_at,
                                ];
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_TASK => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    WarehouseStorageTask::query()
                        ->where('commodity_id', $commodityId)
//                        ->where('created_at', '>=', '2024-03-01 00:00:00')
                        ->whereNotIn('status', [WarehouseStorageTask::STATUS_CANCELED, WarehouseStorageTask::STATUS_REJECTED, WarehouseStorageTask::STATUS_FINISHED])
                        ->chunkById(1000, function ($tasks) use (&$result) {
                            foreach ($tasks as $task) {
                                $result[] = [
                                    'modelName' => self::MODEL_TASK,
                                    'modelId' => $task->id,
                                    'state' => $task->status,
                                    'createdAt' => $task->created_at,
                                ];
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_RETURN_PLAN_ORDER => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询大宗退仓订单， 产品是否被业务占用
                    ReturnPlanEntry::query()
                        ->whereNotIn('state', [ReturnPlanEntry::STATE_CHECKED, ReturnPlanEntry::SHOW_STATE_DELETED])
//                        ->where('created_at', '>=', '2024-03-01 00:00:00')
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($returnPlans) use (&$result) {
                            foreach ($returnPlans as $returnPlan) {
                                $result[] = [
                                    'modelName' => self::MODEL_RETURN_PLAN_ORDER,
                                    'modelId' => $returnPlan->id,
                                    'state' => $returnPlan->state,
                                    'createdAt' => $returnPlan->created_at,
                                ];
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_RETURN_ORDER => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包退件订单， 产品是否被业务占用
                    ReturnOrder::query()
                        ->whereNotIn('state', [ReturnOrder::SHOW_STATE_DELETED, ReturnOrder::STATE_FINISHED])
//                        ->where('created_at', '>=', '2024-03-01 00:00:00')
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($returnOrders) use (&$result) {
                            foreach ($returnOrders as $returnOrder) {
                                $result[] = [
                                    'modelName' => self::MODEL_RETURN_ORDER,
                                    'modelId' => $returnOrder->id,
                                    'state' => $returnOrder->state,
                                    'createdAt' => $returnOrder->created_at,
                                ];
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_RETURN_PLAN_ENTRY_ERRORS => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    ReturnPlanEntryError::query()
                        ->whereIn('state', [
                            // 只有等待换标属于在系统内
                            ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE,
                        ])
                        ->chunkById(1000, function ($errorOrders) use (&$result, $commodityId) {
                            foreach ($errorOrders as $errorOrder) {
                                // 这里去手动查询对应产品，查看能否和 $commodityId 对应上
                                $bulkCommodity = Commodity::query()
                                    ->where('barCode', $errorOrder->new_barcode)
                                    ->first();
                                if ($bulkCommodity->id == $commodityId) {
                                    $result[] = [
                                        'modelName' => self::MODEL_RETURN_PLAN_ENTRY_ERRORS,
                                        'modelId' => $errorOrder->id,
                                        'state' => $errorOrder->state,
                                        'createdAt' => 0,
                                    ];
                                }
                            }
                        });
                    return $result;
                }
            ],
        ];
    }
}
