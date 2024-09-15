<?php

namespace App\Services\CommodityMerge;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Exceptions\LogicException;
use App\Exceptions\PublishCancelException;
use App\Helper;
use App\Jobs\CommodityMerge\QueryBuCommodityBatchJob;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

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
            WarehouseEntry::class => self::MODEL_WAREHOUSE_ENTRY, // 小包头程
            BulkWarehouseEntry::class => self::MODEL_BULK_WAREHOUSE_ENTRY, // 大宗头程
            OutboundOrder::class => self::MODEL_OUTBOUND, // 小包出库单
            BulkOutboundOrder::class => self::MODEL_BULK_OUTBOUND, // 大宗出库单
            WarehouseStorageTask::class => self::MODEL_TASK, // 任务
            ReturnPlanEntry::class => self::MODEL_RETURN_PLAN_ORDER, // 大宗退仓订单
            ReturnOrder::class => self::MODEL_RETURN_ORDER, // 小包退件订单
            ReturnPlanEntryError::class => self::MODEL_RETURN_PLAN_ENTRY_ERRORS, // 异常货物等待处理状态
        ];
    }

    /**
     * 获取业务的开始和完成状态节点
     * 补充，业务的开始节点提前了，从业务开始创建就算业务开始，包括草稿状态，此函数只返回业务完成状态
     * finish 如果变更后的状态 在 finish 列表内容内，说明业务结束了
     * @return array
     */
    public static function buStateNode()
    {
        return [
            WarehouseEntry::class => [
                'finish' => [
                    WarehouseEntry::STATE_ON_SHELVES,
                    WarehouseEntry::SHOW_STATE_DELETED,
                ],
            ],
            BulkWarehouseEntry::class => [
                'finish' => [
                    BulkWarehouseEntry::STATE_ON_SHELVES,
                    BulkWarehouseEntry::SHOW_STATE_DELETED,
                ],
            ],
            OutboundOrder::class => [
                'finish' => [
                    OutboundOrder::STATE_FINISHED,
                ],
            ],
            BulkOutboundOrder::class => [
                'finish' => [
                    BulkOutboundOrder::STATE_FINISHED,
                ],
            ],
            WarehouseStorageTask::class => [
                'finish' => [
                    WarehouseStorageTask::STATUS_FINISHED,
                    WarehouseStorageTask::STATUS_CANCELED,
                    WarehouseStorageTask::STATUS_REJECTED,
                ],
            ],
            ReturnPlanEntry::class => [
                'finish' => [
                    ReturnPlanEntry::STATE_CHECKED,
                ],
            ],
            ReturnOrder::class => [
                'finish' => [
                    ReturnOrder::STATE_FINISHED,
                ],
            ],
            ReturnPlanEntryError::class => [
                'finish' => [
                    ReturnPlanEntryError::STATE_BARCODE_CHANGED,
                ],
            ],
            WarehouseEntriesStocktake::class => [
                'finish' => [
                    WarehouseEntriesStocktake::STATUS_CANCELED,
                    WarehouseEntriesStocktake::STATUS_REJECTED,
                    WarehouseEntriesStocktake::STATUS_FINISHED,
                ],
            ],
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
     * 异步查询
     */
    public static function asyncQueryData(array $modelList, $publishKey, $commodityId)
    {
        self::validateModelList($modelList);
        $result = [];
        // 分发查询任务进行查询
        QueryBuCommodityBatchJob::dispatch($modelList, $publishKey, $commodityId)->onQueue('commodity_merge');

        // 接受异步查询结果
        $subscribeCount = 0;
        try {
            Redis::subscribe([$publishKey], function ($message) use (&$subscribeCount, &$result, $publishKey, $modelList) {
                $subscribeCount++;
                $message = json_decode($message, true);
                $result[$message['modelName']] = $message['state'] == 'ok' ? $message['result'] : null;
                print_r($message);

                if ($subscribeCount === count($modelList) || $message['state'] == 'all_error') {
                    Redis::unsubscribe([$publishKey]);
                    throw new PublishCancelException('取消订阅频道：' . $publishKey);
                }
            });
        } catch (PublishCancelException $e) { /** @phpstan-ignore-line */
            // 进行跳出监听，
        }

        // 异步查询失败的在重新进行查询
        foreach ($result as $modelName => $data) {
            if (is_null($data)) {
                $result[$modelName] = self::baseModelQuery($commodityId)[$modelName]['func']();
            }
        }

        return $result;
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
     * 获取当前业务涉及到的产品id
     */
    public static function getBuCommodityIds($modelName, $modelId)
    {
        switch ($modelName) {
            case WarehouseEntry::class:
            case BulkWarehouseEntry::class:
            case OutboundOrder::class:
            case BulkOutboundOrder::class:
            case ReturnOrder::class:
            case ReturnPlanEntry::class:
            case WarehouseEntriesStocktake::class:
                $query = $modelName::query()
                    ->with(['items'])
                    ->where('id', $modelId)
                    ->withTrashed()
                    ->first();
                if (empty($query->items)) {
                    return [];
                }
                return $query->items
                    ->pluck('commodity_id')
                    ->unique()
                    ->toArray();
            case WarehouseStorageTask::class:
                $commodityId = WarehouseStorageTask::query()
                    ->where('id', $modelId)
                    ->first()
                    ->commodity_id;
                return [$commodityId];
            case ReturnPlanEntryError::class:
                return ReturnPlanEntryError::query()
                    ->with(['entryBox.items'])
                    ->where('id', $modelId)
                    ->withTrashed()
                    ->first()
                    ->entryBox
                    ->items
                    ->pluck('commodity_id')
                    ->unique()
                    ->toArray();
            default:
                return [];
        }
    }

    /**
     * 获取对应模型的查询条件以及条件判断
     */
    public static function baseModelQuery($commodityId)
    {
        if (!Redis::exists('white_data_sorted_set')) {
            $whiteData = Helper::readCsv(config_path('commoditymerge/whiteData.csv'));
            $whiteData = collect($whiteData);
            $whiteData = $whiteData->map(function ($item) {
                $item['commodity_id'] = str_replace("\t", '', $item['commodity_id']);
                return $item;
            });

            $whiteData->each(function ($item) {
                $key = $item['entry'] . '_' . $item['commodity_id']; // 构建复合键
                Redis::zadd('white_data_sorted_set', 0, $key); // 将键存储到有序集合，分数为 0
            });
        }

        return [
            // 小包头程
            self::MODEL_WAREHOUSE_ENTRY => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包头程单， 产品是否被业务占用
                    WarehouseEntry::query()
                        ->with('items')
                        ->whereNotIn('state', [WarehouseEntry::SHOW_STATE_DELETED])
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($entrys) use (&$result, $commodityId) {
                            foreach ($entrys as $entry) {
                                // 属于白名单 直接返回
                                $key = $entry->entryId . '_' . $commodityId;
                                if (Redis::zscore('white_data_sorted_set', $key) !== null) {
                                    Helper::writeLog('commodity-merge-bu-check', '触发白名单机制，小包头程编号：' . $entry->entryId . '；对应产品：' . $commodityId . '；使用的上架百分比：' . 0);
                                    return ;
                                }
                                // 小包头程单这里比较特殊，小包头程单有完成状态，但是首次上架之后就算完成，要查看对应产品是否满足计划数量(此处逻辑不严谨，需要修改)
                                // @phpstan-ignore-next-line
                                if ($entry->state != WarehouseEntry::STATE_ON_SHELVES) {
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
            self::MODEL_BULK_WAREHOUSE_ENTRY => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包头程单， 产品是否被业务占用
                    BulkWarehouseEntry::query()
                        ->with('items')
                        ->whereNotIn('state', [WarehouseEntry::SHOW_STATE_DELETED])
                        ->whereHas('items', function ($query) use ($commodityId) {
                            return $query->where('commodity_id', $commodityId);
                        })
                        ->chunkById(1000, function ($entrys) use (&$result, $commodityId) {
                            foreach ($entrys as $entry) {
                                // 属于白名单 直接返回
                                $key = $entry->entryId . '_' . $commodityId;
                                if (Redis::zscore('white_data_sorted_set', $key) !== null) {
                                    Helper::writeLog('commodity-merge-bu-check', '触发白名单机制，大宗头程编号：' . $entry->entryId . '；对应产品：' . $commodityId . '；使用的上架百分比：' . 0);
                                    return ;
                                }
                                // 大宗头程单这里比较特殊，大宗头程单有完成状态，但是首次上架之后就算完成，要查看对应产品是否满足计划数量(此处逻辑不严谨，需要修改)
                                // @phpstan-ignore-next-line
                                if ($entry->state != WarehouseEntry::STATE_ON_SHELVES) {
                                    $result[] = [
                                        'modelName' => self::MODEL_BULK_WAREHOUSE_ENTRY,
                                        'modelId' => $entry->id,
                                        'state' => $entry->state,
                                        'createdAt' => $entry->created_at,
                                    ];
                                } else {
                                    // 新增一个白名单，对应头程的对应SKU手动设置上架百分比
                                    $whiteList = [
                                        [
                                            'id' => 'BA824632110220002',
                                            'commodityId' => '97694',
                                            'rate' => 0.1,
                                        ]
                                    ];
                                    // 这时候状态就是 已上架的状态，查看对应产品的上架数量是否和已上架一致
                                    $commodityItem = $entry->items->filter(function ($item) use ($commodityId) {
                                        return $item->commodity_id == $commodityId;
                                    });
                                    // 默认上架百分比
                                    $rate = 0.8;
                                    // 查看当前头程和产品是否处于白名单当中
                                    $white = collect($whiteList)->filter(function ($data) use ($entry, $commodityId) {
                                        return $data['id'] == $entry->entryId && $data['commodityId'] == $commodityId;
                                    })->first();
                                    if ($white) {
                                        $rate = $white['rate'];
                                        Helper::writeLog('commodity-merge-bu-check', '触发白名单机制，大宗头程编号：' . $entry->entryId . '；对应产品：' . $commodityId . '；使用的上架百分比：' . $rate);
                                    }
                                    if ($commodityItem->sum('mounted_count') < ($commodityItem->sum('count') * $rate)) {
                                        // 计划数量和上架数量不一致，这种情况也记录下来
                                        $result[] = [
                                            'modelName' => self::MODEL_BULK_WAREHOUSE_ENTRY,
                                            'modelId' => $entry->id,
                                            'state' => $entry->state,
                                            'createdAt' => $entry->created_at,
                                        ];
                                    }
                                }
                            }
                        });
                    return $result;
                }
            ],
            self::MODEL_OUTBOUND => [
                'func' => function () use ($commodityId) {
                    $result = [];
                    // 查询小包出库单， 产品是否被业务占用
                    OutboundOrder::query()
                        ->whereNotIn('state', [OutboundOrder::STATE_FINISHED])
                        ->where('created_at', '>=', '2024-03-01 00:00:00')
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
                        ->where('created_at', '>=', '2024-03-01 00:00:00')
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
                        ->where('created_at', '>=', '2024-03-01 00:00:00')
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
                        ->where('created_at', '>=', '2024-03-01 00:00:00')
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
                        ->where('created_at', '>=', '2024-03-01 00:00:00')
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
                                $bulkCommodity = BulkCommodity::query()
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
