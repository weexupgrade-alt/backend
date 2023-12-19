<?php

namespace App;

use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BackendTask\BTaskRobotOrderJobCancel;
use App\Services\BackendTask\BTaskRobotOrderJobNew;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Contracts\Container\BindingResolutionException;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Log\InvalidArgumentException as LogInvalidArgumentException;
use Throwable;

/**
 * @property string|null $bulk_print_state
 * @property string|null $batchable_type
 * @property string|null $label_url
 * @property string|null $bulk_print_error
 * @property Collection|null $orders
 */
class BatchOutboundOrder extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public const STATE_SORTING = 'sorting';
    public const STATE_SORTED = 'sorted';

    public const BULK_PRINT_ERR = 'bulk_print_err'; //大宗批量打印失败
    public const BULK_PRINT_SUCCESS = 'bulk_print_success'; //大宗批量打印成功
    public const BULK_PRINTING = 'bulk_printing'; //大宗批量打印中


    public const CACHE_FIELD_ORDER_ITEMS_COUNT = 'cached_order_items_count';

    public const SORT_WITH_MANUAL   = 'manual';
    public const SORT_WITH_ROBOT    = 'robot';

    public const SORT_AREA_RACK     = 'rack';
    public const SORT_AREA_STACK    = 'stack';
    public const SORT_AREA_MIX      = 'mix';

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id'     => '拣货批次',
        'isHold' => '是否暂停',
        'batchIds' => '拣货批次ids',
        'robotJobIds' => '机器人作业ids',
        'robotJobId' => '机器人作业',
        'robotJobs' => '机器人作业列表',
    ];

    protected $casts = [
        'robot_completed' => 'bool',
        'robot_job_created' => 'bool',
    ];

    protected $appends = [
        'show_state',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [static::STATE_SORTING, static::STATE_SORTED];

        $defaultState = static::STATE_SORTING;

        $events = [
            [
                'name' => 'finish_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_SORTED,
                'before' => function () {
                    $this->orders->each(function ($order) {
                        // 跳过机器人拣货作业未完成的订单
                        if (BatchOutboundOrder::SORT_WITH_ROBOT == $this->sort_with) {
                            $robotOrderJob = $this->robotOrderJobs()
                                ->whereHas('tasks', function (Builder $query) use ($order) {
                                    $query->where([
                                        ['orderable_id', $order->id],
                                        ['orderable_type', OutboundOrder::class],
                                    ]);
                                })
                                ->orderByDesc('created_at')
                                ->first();

                            if (
                                \in_array($robotOrderJob->state, [
                                    RobotOrderJob::STATE_CANCELED,
                                    RobotOrderJob::STATE_REJECT,
                                    RobotOrderJob::STATE_FAILED,
                                ])
                            ) {
                                return false;
                            }
                        }

                        if (!$order->hasSorted()) {
                            $order->runEvent('finish_sort');
                        }
                    });
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function orders()
    {
        if ($this->batchable_type == OutboundOrder::class) {
            return $this->hasMany(OutboundOrder::class, 'batch_id')->withTrashed();
        } else {
            return $this->hasMany(BulkOutboundOrder::class, 'batch_id')->withTrashed();
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function robotOrderJobs()
    {
        return $this->hasMany(RobotOrderJob::class, 'batch_id');
    }

    public function getShowStateAttribute()
    {
        return $this->state;
    }

    /*public static function markOrderItemsCountUpdate($orderId) {
        //要做一个单例池，根据orderId获取batchId
        DataCaches::markForUpdate(static::class, $batchId, static::CACHE_FIELD_ORDER_ITEMS_COUNT);
    }*/

    //从缓存中读取批次的三个数据：订单数、sku数、商品数；如果检查到缓存需要更新，则更新后再读取
    public function makeCachedOrderItemsCount($appendFields = false, $forceRefresh = false)
    {
        $field = static::CACHE_FIELD_ORDER_ITEMS_COUNT;
        //获取关联的dataCache实例用来存取缓存，以及缓存是否需要更新的flag。如果flag不为false，则需要更新缓存。
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            //更新缓存
            $dataCache->updateCache($field, $this->countOrderItems(), false);
        }
        //读取最新的缓存
        $this->{$field} = $dataCache->getCache($field);

        //根据业务需要的其它逻辑
        if ($appendFields) {
            $this->order_count = $this->{$field}['order_count'];
            $this->sku_count = $this->{$field}['sku_count'];
            $this->commodity_count = $this->{$field}['commodity_count'];
            if (isset($this->{$field}['pac_ss_count'])) {
                $this->pac_ss_count = $this->{$field}['pac_ss_count'];
            }
        }
    }

    //实时计算批次的三个数据：订单数、sku数、商品数
    public function countOrderItems()
    {
        $orderCount = 0;
        $commodityCount = 0;
        $commodityList = [];
        // 如果小包分拣批次中包含PAC_SS订单，则该批次隐藏打印标签按钮
        // https://github.com/zipto/backend-app/issues/1933
        $pacSSCount = 0;
        if ($this->batchable_type == OutboundOrder::class) {
            $query = OutboundOrder::query();
        } else {
            $query = BulkOutboundOrder::query();
        }
        $orders = $query
            ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
            ->setEagerLoads([])
            ->where('batch_id', $this->id)
            ->get();
        foreach ($orders as $order) {
            if ($this->batchable_type == OutboundOrder::class) {
                if ($order->shipping_channel_key == 'PAC_SS') {
                    $pacSSCount++;
                }
            }
            $order->setAppends([]);
            foreach ($order->items as $item) {
                if (!isset($commodityList[$item->commodity_id])) {
                    $commodityList[$item->commodity_id] = true;
                }
                $commodityCount += $item->count;
            }
            $orderCount++;
        }
        $skuCount = count($commodityList);
        return [
            'order_count' => $orderCount,
            'sku_count' => $skuCount,
            'commodity_count' => $commodityCount,
            'pac_ss_count' => $pacSSCount,
        ];
    }


    /**
     * 大宗批量打印成功时的回调
     */
    public function bulkPrintSuccess($label)
    {
        $this->bulk_print_state = static::BULK_PRINT_SUCCESS;
        $this->label_url = $label;
        $this->save();
    }

    /**
     * 大宗批量打印失败时的回调
     * @param $msg 失败时候的信息：比如xxx订单的 第x个箱子打印失败
     */
    public function bulkPrintError($msg)
    {
        DB::transaction(function () use ($msg) {
            $this->orders->each(function ($order) {
                $order->runEvent('cancel_sort');
            });
            $this->bulk_print_state = static::BULK_PRINT_ERR;
            $this->bulk_print_error = $msg;
            $this->save();
            $this->delete();
        });
    }

    public function createRobotOrderJob($adminId, bool $isHold)
    {
        DB::transaction(function () use ($adminId, $isHold) {
            /** @var OutboundOrder $order */
            foreach ($this->orders as $order) {
                $singleUnit = 1 == $order->items->count() ? true : false;
                // 创建 orderJob
                /** @var RobotOrderJob $orderJob */
                $orderJob = RobotOrderJob::create([
                    'warehouse_id'  => $this->warehouse_id,
                    'batch_id'  => $this->id,
                    'admin_id'      => $adminId,
                    'state'         => RobotOrderJob::STATE_SENDING,
                    'is_new_hold'   => $isHold,
                    'job_date'      => \now(),
                    'job_method'    =>  $singleUnit ? RobotOrderJob::JOB_METHOD_SINGLE : RobotOrderJob::JOB_METHOD_STANDARD,
                    'job_priority'  => 0,
                    // 'job_priority_group'  => null,
                    'single_unit'   => $singleUnit,
                ]);

                // 构造 task 数据
                $tasks = [];
                /** @var OrderItem $item */
                foreach ($order->items as $item) {
                    // 考虑密集区发货区分-密集区可能有多个储位-建多个task
                    // 查询商品发货区域
                    $storageArea = Commodity::getOutboundAreaStatic($item->commodity_id, $this->warehouse_id);

                    $taskData = [
                        'warehouse_id'          => $this->warehouse_id,   // 仓库id
                        'container_id'          => '',                                  // 储位id,根据不同发货区域的下架方案取值
                        'storage_area'          => '',                                  // 储位区域 - 英文编号,根据不同发货区域的下架方案取值
                        'user_id'               => $adminId,                            // 用户（管理员）id
                        'commodity_id'          => $item->commodity_id,                 // 商品id
                        'orderable_id'          => $order->id,                          // 订单id
                        'orderable_type'        => OutboundOrder::class,                // 订单类型
                        'order_sn'              => $order->orderId,
                        // 'order_line_id'         => '',                           // 任务相关的订单行号 sku 顺序
                        // 'order_task_id'         =>  '生成规则',                  // 与任务相关的订单任务标识符 - 自己生成 - 唯一 直接用 task 表主键id
                        'state'                 => RobotOrderJobTask::STATE_CREATED,    // 任务状态
                        'cust_owner'            => 'ZIPTO',                             // 客户或客户标识符，固定值 ZIPTO
                        'site_id'               => $order->warehouse->code,             // 上架作业的站点标识 - 仓库英文编号
                        // 'task_status'           => '',                               // task 状态，回调时处理
                        'task_type'             => RobotOrderJobTask::TASK_TYPE_PICK,   // 正在执行的任务类型
                        // 'task_sequence'         => 0,                                   // 目前未使用
                        // 'task_sub_sequence'     => 0,                                   // 目前未使用
                        // 'task_travel_priority'  => 0,                                   // 目前未使用
                        'task_location'         => '',                                     // 仓库位置，区域-储位编号，根据不同发货区域的下架方案取值
                        // 'task_zone'             => '待确定',                            // 仓库区域
                        // 'task_work_area'        => '待确定',                            // 仓库工作区域
                        // 'task_qty'              => $item->count,                        // 任务数量
                        // 'exec_qty'              => 0,                                    // 拣选数量-回调时更新
                        // 'exec_user'             => '',                                   // 完成任务的用户-完成回调时处理
                        // 'exec_date'             => '',                                   // 完成的日期-完成回调时处理
                        // 'exec_robot'            => '',                                   // 完成任务的机器人-回调时处理
                        // 'execption_code'        => '',                                   // 拣选异常代码-回调时处理
                        // 'execption_reason'      => '',                                   // CODE为SHORT时额外参数-回调时处理
                        'item_no'                  => $item->commodity->SKU,            // 商品编码SKU
                        'item_upc'                 => $item->commodity->barCode,        // 商品barcode
                        'item_desc'                => $item->commodity->description,    // 物品描述
                        // 'item_style'               => '待定',                   // 物品的款式
                        // 'item_color'               => '待定',                   // 物品的颜色
                        // 'item_size'                => '待定',                   // 物品的尺寸，
                        'item_length'              => $item->commodity->length,         // 物品长
                        'item_width'               => $item->commodity->width,          // 物品宽
                        'item_height'              => $item->commodity->height,         // 物品高
                        'item_weight'              => $item->commodity->weight,         // 物品重
                        'item_image_url'           => $item->commodity->imageUrl,       // 物品图片 url
                        // 'lot_no'                   => '',                               // 物品的批号
                        // 'capture_lot_no'           => '',                               // 是否在拣选过程中捕获批号
                        // 'serial_no'                => '',                               // 物品的序列号
                        // 'capture_serial_no'        => '',                               // 是否在拣选过程中捕获序列号
                        // 'capture_serial_no_qty'    => 0,                                // 需要捕获的序列号数量
                        // 'exec_barcode'             => '',                               // 用于确认拣选的物品的条形码的值
                    ];

                    // 流通区一个储位下架方案
                    if (Warehouse::AREA_RACK == $storageArea) {
                        // 读出下架方案
                        $backLog = WarehousesStorageCommoditiesBacklog::with('commodity')->where([
                            'source_id'     => $item->orderable_id,
                            'commodity_id'  => $item->commodity_id,
                        ])->first();

                        $taskData['task_qty']       = $backLog->count;
                        $taskData['order_line_id']  = count($tasks) + 1;
                        $taskData['container_id']   = $backLog->container_id;
                        $taskData['storage_area']   = $backLog->storage_area;
                        $taskData['task_location']  = $backLog->storage_area . '-' . $backLog->container_id;

                        $tasks[] = $taskData;
                    // 密集区可能有多个储位的下架方案
                    } elseif (Warehouse::AREA_STACK == $storageArea) {
                        // 读出下架方案
                        $backLogs = WarehousesStorageCommoditiesBacklog::with('commodity')->where([
                            'source_id' => $item->orderable_id,
                            'commodity_id' => $item->commodity_id,
                        ])->get();

                        // 一个储位一个task
                        foreach ($backLogs as $backLog) {
                            $taskData['task_qty']       = $backLog->count;
                            $taskData['order_line_id']  = count($tasks) + 1;
                            $taskData['container_id']   = $backLog->container_id;
                            $taskData['storage_area']   = $backLog->storage_area;
                            $taskData['task_location']  = $backLog->storage_area . '-' . $backLog->container_id;
                            $tasks[] = $taskData;
                        }
                    }

                    // 单个 sku 但是商品数量大于 1 时，更新为 standard 模式
                    if ($orderJob->single_unit && $item->count > 1) {
                        $orderJob->single_unit = false;
                        $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
                        $orderJob->save();
                    }
                }

                $orderJob->tasks()->createMany($tasks);
            }

            // 更新该批次为机器人分拣，是否已创建机器人作业为 true
            $this->sort_with = BatchOutboundOrder::SORT_WITH_ROBOT;
            $this->robot_job_created = \true;
            $this->save();
        });

        // 创建新建作业 Event
        $robotJobs = [];
        /** @var RobotOrderJob $robotOrderJob */
        foreach ($this->robotOrderJobs as $robotOrderJob) {
            $robotJobs[$robotOrderJob->id] = $robotOrderJob->newEvent();
        }

        // 推送机器人作业
        $btask = BTaskRobotOrderJobNew::makeNew(
            $this->robotOrderJobs()->pluck('id')->toArray(),
            AdminUser::query()->find($adminId),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY,
            ]
        );

        $btask->dispatch('robot');
    }

    /**
     * 取消机器人分拣作业
     * @param EloquentCollection $robotOrderJobs
     * @param bool $deleteOrderJob 是否删除作业
     * @return void
     * @throws BindingResolutionException
     * @throws Exception
     * @throws LogInvalidArgumentException
     * @throws Throwable
     */
    public static function cancelRobotSort(EloquentCollection $robotOrderJobs, bool $deleteOrderJob = false)
    {
        $robotJobs = DB::transaction(function () use ($robotOrderJobs, $deleteOrderJob) {
            $robotJobs = [];
            /** @var RobotOrderJob $robotOrderJob */
            foreach ($robotOrderJobs as $robotOrderJob) {
                if (RobotOrderJob::STATE_HOLD == $robotOrderJob->state) {
                    $robotOrderJob->state = RobotOrderJob::STATE_CANCELING_FROM_HOLD;
                } elseif (RobotOrderJob::STATE_PROCESSING == $robotOrderJob->state) {
                    $robotOrderJob->state = RobotOrderJob::STATE_CANCELING_FROM_PROCESSING;
                } elseif (RobotOrderJob::STATE_ACCEPT == $robotOrderJob->state) {
                    $robotOrderJob->state = RobotOrderJob::STATE_CANCELING_FROM_ACCEPT;
                }

                // 删除订单对应的作业&下属 task
                if ($deleteOrderJob) {
                    $robotOrderJob->tasks()->delete();
                    $robotOrderJob->delete();
                }

                $robotOrderJob->save();
                $robotJobs[$robotOrderJob->id] = $robotOrderJob->cancelEvent();

                // 释放料箱
                $robotOrderJob->releaseToteBin();

                // 订单退回到「等待分拣」状态
                /** @var OutboundOrder $outboundOrder */
                $outboundOrder = $robotOrderJob->tasks[0]->orderable;
                if (OutboundOrder::STATE_SORTING == $outboundOrder->state) {
                    $outboundOrder->runEvent('cancel_sort');
                }
            }
            return $robotJobs;
        });

        $btask = BTaskRobotOrderJobCancel::makeNew(
            $robotOrderJobs->pluck('id')->toArray(),
            \auth('admin')->user() ?? new AdminUser(),
            [
                'robotJobs' => $robotJobs,
                'concurrency' => RobotOrderJob::BTASK_CONCURRENCY * 10,
            ]
        );
        $btask->dispatch('robot');
    }

    /**
     * 检查批次下的拣货作业是否全部完成
     * @return bool
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function checkIsRobotCompleted()
    {
        // 查询未完成作业对的数量
        $notCompleteNum = $this->robotOrderJobs()
            ->where('state', '<>', RobotOrderJob::STATE_COMPLETED)
            ->count();

        if (0 == $notCompleteNum) {
            $this->robot_completed = true;
        } else {
            $this->robot_completed = false;
        }

        $this->save();
        return $this->robot_completed;
    }
}
