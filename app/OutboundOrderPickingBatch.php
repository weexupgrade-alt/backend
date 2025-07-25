<?php

namespace App;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\BackendTask\BTaskRobotOrderJobCancel;
use App\Services\Business\BackendTask\BTaskRobotOrderJobNew;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\Services\HybridPicking\ToteService;
use App\Services\HybridPicking\OrderJobService;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Log\InvalidArgumentException as LogInvalidArgumentException;
use Throwable;

/**
 * App\OutboundOrderPickingBatch
 *
 * @property string|null $bulk_print_state
 * @property string|null $batchable_type
 * @property string|null $label_url
 * @property string|null $bulk_print_error
 * @property string|null $sort_with
 * @property Collection|null $orders
 * @property int $id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property string $sort_with 拣货方式：机器人/人工
 * @property string|null $sort_area 拣货区域：流通区/rack,密集区/stack,混合/mix
 * @property bool $robot_completed 机器人拣货是否完成
 * @property bool $robot_job_created 机器人拣货作业是否创建
 * @property bool $hybrid_completed 混合拣货是否完成
 * @property bool $hybrid_job_created 机器人拣货作业是否创建
 * @property array $layer 本拣货批次对应储位的层级
 * @property-read EloquentCollection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $actions
 * @property-read mixed $show_state
 * @property-read int|null $orders_count
 * @property-read EloquentCollection|RobotOrderJob[] $robotOrderJobs
 * @property-read EloquentCollection|HybridPickingOrderJob[] $hybridPickingOrderJobs
 * @property-read int|null $robot_order_jobs_count
 * @property-read EloquentCollection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class OutboundOrderPickingBatch extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    public const STATE_SORTING = 'sorting';
    public const STATE_SORTED = 'sorted';

    public const BULK_PRINT_ERR = 'bulk_print_err'; //大宗批量打印失败
    public const BULK_PRINT_SUCCESS = 'bulk_print_success'; //大宗批量打印成功
    public const BULK_PRINTING = 'bulk_printing'; //大宗批量打印中


    public const CACHE_FIELD_ORDER_ITEMS_COUNT = 'cached_order_items_count';

    public const SORT_WITH_MANUAL   = 'manual';
    public const SORT_WITH_ROBOT    = 'robot';
    public const SORT_WITH_HYBRID    = 'hybrid'; // 混合拣货模式，人工+料箱，并在未来接入手持设备

    public const SORT_AREA_RACK     = 'rack';
    public const SORT_AREA_STACK    = 'stack';
    public const SORT_AREA_MIX      = 'mix';

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    // @codingStandardsIgnoreStart
    public static $validationAttributes = [
        'id'     => '拣货批次',
        'isHold' => '是否暂停',
        'batchIds' => '拣货批次ids',
        'robotJobIds' => '机器人作业ids',
        'robotJobId' => '机器人作业',
        'robotJobs' => '机器人作业列表',
        'orderType' => '订单类型',
        'ids' => '批次订单',
        'sortWith' => '分拣方式',
        'hybridPickingJobIds' => '混合拣货作业ids',
        'hybridPickingJobId' => '混合拣货作业',
        'hybridPickingJob' => '混合拣货作业列表',
    ];
    // @codingStandardsIgnoreEnd

    protected $casts = [
        'robot_completed' => 'bool',
        'robot_job_created' => 'bool',
        'layer' => 'array',
    ];

    protected $appends = [
        'show_state',
        'actions',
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
                    // 机器人拣货直接跳过对订单的 finish_sort 处理，因为机器人在拣货作业完成时已自动执行了该操作
                    // 混合拣货直接跳过对订单的 finish_sort 处理，因为混合在拣货作业完成时已自动执行了该操作
                    if (in_array($this->sort_with, [static::SORT_WITH_ROBOT, static::SORT_WITH_HYBRID])) {
                        return false;
                    }

                    $this->orders->each(function ($order) {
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

    public function getActionsAttribute()
    {
        // view 查看
        // view-pick-list 查看分拣单
        // cancel 撤销
        // finish 完成
        // print-label 打印标签

        // sort-with-robot 机器人分拣
        // robot-pick-status 机器人分拣状态

         return $this->getAdminActions();
    }

    public function getAdminActions()
    {
        // 默认显示查看和查看分拣单
        $actions = ['view','view-pick-list'];

        // 人工分拣始终显示打印标签
        if ($this->sort_with == static::SORT_WITH_MANUAL) {
            // 如果小包分拣批次中包含PAC_SS订单，则该批次隐藏打印标签按钮
            // https://github.com/zipto/backend-app/issues/1933
            if (!isset($this->pac_ss_count) || $this->pac_ss_count == 0) {
                $actions = array_merge($actions, ['print-label']);
            }
        }

        // 分拣中
        if ($this->state == static::STATE_SORTING) {
            // 人工分拣或机器人分拣却没推送作业时，显示撤销
            if (!$this->robot_job_created) {
                $actions = array_merge($actions, ['cancel']);
            }
            // 如果机器人分拣
            if ($this->sort_with == static::SORT_WITH_ROBOT) {
                // 未推送机器人作业时，显示推送机器人作业
                if (!$this->robot_job_created) {
                    $actions = array_merge($actions, ['sort-with-robot']);
                } else {
                    // 已推送时显示：机器人分拣状态
                    $actions = array_merge($actions, ['robot-pick-status']);
                    if ($this->robot_completed) {
                        // 机器人完成拣货时，显示完成
                        $actions = array_merge($actions, ['finish']);
                    }
                }
            } else {
                // 人工分拣一直显示完成
                $actions = array_merge($actions, ['finish']);
            }
        } else {
            if ($this->sort_with == static::SORT_WITH_ROBOT) {
                // 机器人分拣显示机器人分拣状态
                $actions = array_merge($actions, ['robot-pick-status']);
            }
        }
        return $actions;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function robotOrderJobs()
    {
        return $this->hasMany(RobotOrderJob::class, 'batch_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function hybridPickingOrderJobs()
    {
        return $this->hasMany(HybridPickingOrderJob::class, 'batch_id');
    }

    public function getShowStateAttribute()
    {
        return $this->state;
    }

    /**
     * @desc 获取label_url时候自动转换为oss绝对路径
     * @param $labelUrl
     * @return string|null
     */
    public function getLabelUrlAttribute($labelUrl): ?string
    {
        return Helper::ossUrl($labelUrl);
    }

    /**
     * @desc 保存图片地址时候自动转换为oss相对路径
     * @param $labelUrl
     * @return void
     */
    public function setLabelUrlAttribute($labelUrl): void
    {
        $this->attributes['label_url']  = Helper::ossPath($labelUrl);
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
        // 去掉渠道显性判断 PAC_SS 2. 是否用户自定义渠道
        // 如果小包分拣批次中包含 PAC_SS「用户自定义渠道」 订单，则该批次隐藏打印标签按钮
        // https://github.com/zipto/backend-app/issues/1933
        $userDefinedChannelOrderCount = 0;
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
                /** @var ShippingChannel $shippingChannel */
                $shippingChannel = $order->getShippingChannel();
                if ($shippingChannel && $shippingChannel->isUserDefined()) { /** @phpstan-ignore-line */
                    $userDefinedChannelOrderCount++;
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
            'pac_ss_count' => $userDefinedChannelOrderCount,
        ];
    }


    /**
     * 大宗批量打印成功时的回调
     * @deprecated
     */
    public function bulkPrintSuccess($label)
    {
        Helper::deprecatedLog('bulkPrintSuccess');
        $this->bulk_print_state = static::BULK_PRINT_SUCCESS;
        $this->label_url = $label;
        $this->save();
    }

    /**
     * 大宗批量打印失败时的回调
     * @deprecated
     * @param $msg 失败时候的信息：比如xxx订单的 第x个箱子打印失败
     */
    public function bulkPrintError($msg)
    {
        Helper::deprecatedLog('bulkPrintError');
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
            /** @var OutboundOrder|BulkOutboundOrder $order */
            foreach ($this->orders as $order) {
                // 订单已删除则跳过创建作业
                if (null != $order->deleted_at) {
                    continue;
                }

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
                    $taskData = [
                        'warehouse_id'          => $this->warehouse_id,   // 仓库id
                        'container_id'          => '',                                  // 储位id,根据不同发货区域的下架方案取值
                        'storage_area'          => '',                                  // 储位区域 - 英文编号,根据不同发货区域的下架方案取值
                        'user_id'               => $adminId,                            // 用户（管理员）id
                        'commodity_id'          => $item->commodity_id,                 // 商品id
                        'orderable_id'          => $order->id,                          // 订单id
                        'orderable_type'        => $this->batchable_type,               // 订单类型(OutboundOrder/BulkOutboundOrder)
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

                    // 读出所有下架方案，构造 task 数据
                    // 读出下架方案
                    $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
                        ->where([
                            'source_id' => $order->id,
                            'commodity_id' => $item->commodity_id,
                            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                        ])
                        ->get();

                    // 一个储位一个task
                    $backLogTotalCount = 0;
                    foreach ($backLogs as $backLog) {
                        // 统计下架方案商品总数
                        $backLogTotalCount += $backLog->count;

                        // 储位是否存在
                        $index = null;
                        array_walk($tasks, function ($item, $key) use (&$index, $backLog) {
                            if ($item['task_location'] === $backLog->storage_area . '-' . $backLog->container_id) {
                                $index = $key;
                                return false;
                            }
                        });
                        // 存在则累加数量
                        if (null !== $index) {
                            $tasks[$index]['task_qty'] += $backLog->count;
                            continue;
                        }

                        $taskData['task_qty']       = $backLog->count;
                        $taskData['order_line_id']  = count($tasks) + 1;
                        $taskData['container_id']   = $backLog->container_id;
                        $taskData['storage_area']   = $backLog->storage_area;
                        $taskData['task_location']  = $backLog->storage_area . '-' . $backLog->container_id;
                        $tasks[] = $taskData;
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
            $this->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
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
        if (count($robotJobs) > 0) {
            $btask = BTaskRobotOrderJobNew::makeNew(
                $this->robotOrderJobs()->pluck('id')->toArray(),
                ($adminId == '0' ? new AdminUser() : AdminUser::query()->find($adminId)), //自动创建的机器人拣货批次的管理员ID是 0
                [
                    'robotJobs' => $robotJobs,
                    'concurrency' => RobotOrderJob::BTASK_CONCURRENCY * 2,
                ]
            );

            $btask->dispatch('robot');
        } else {
            $this->checkIsRobotCompleted();
        }
    }

    /**
     * 取消机器人分拣作业
     * @param EloquentCollection $robotOrderJobs
     * @return void
     * @throws BindingResolutionException
     * @throws Exception
     * @throws LogInvalidArgumentException
     * @throws Throwable
     */
    public static function cancelRobotSort(EloquentCollection $robotOrderJobs)
    {
        $robotJobs = DB::transaction(function () use ($robotOrderJobs) {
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

                $robotOrderJob->save();
                $robotJobs[$robotOrderJob->id] = $robotOrderJob->cancelEvent();

                // 释放料箱
                $robotOrderJob->releaseToteBin();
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
        $btask->dispatch('robot', true);
    }

    /**
     * 检查机器人拣货批次下的拣货作业是否完成
     * @return bool
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function checkIsRobotCompleted()
    {
        // 如果已完成直接返回结果
        if ($this->robot_completed) {
            return $this->robot_completed;
        }

        // 拣货类型为机器人且未完成时进行检查
        if (self::SORT_WITH_ROBOT == $this->sort_with) {
            // 查询未完成作业对的数量
            $notCompleteNum = $this->robotOrderJobs()
                ->whereNotIn('state', [
                    RobotOrderJob::STATE_CANCELED,
                    RobotOrderJob::STATE_REJECT,
                    RobotOrderJob::STATE_FAILED,
                    RobotOrderJob::STATE_SORTED,
                    RobotOrderJob::STATE_SCANNED,
                    RobotOrderJob::STATE_OUTBOUND,
                    RobotOrderJob::STATE_COMPLETED,
                    RobotOrderJob::STATE_MANUAL_SORTED,
                    RobotOrderJob::STATE_DESTROYED,
                    RobotOrderJob::STATE_DELETED,
                ])
                ->count();

            if (0 == $notCompleteNum) {
                $this->robot_completed = true;
            } else {
                $this->robot_completed = false;
            }
            $this->save();
        }
        return $this->robot_completed;
    }

    /**
     * 检查混合拣货批次下的拣货作业是否完成
     * @return bool
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function checkIsHybridCompleted()
    {
        // 如果已完成直接返回结果
        if ($this->hybrid_completed) {
            return $this->hybrid_completed;
        }

        // 拣货类型为混合拣货且未完成时进行检查
        if (self::SORT_WITH_HYBRID == $this->sort_with) {
            // 查询未完成作业对的数量
            $notCompleteNum = $this->hybridPickingOrderJobs()
                ->whereNotIn('state', [
                    HybridPickingOrderJob::STATE_CANCELED,
                    HybridPickingOrderJob::STATE_FAILED,
                    HybridPickingOrderJob::STATE_SORTED,
                    HybridPickingOrderJob::STATE_SCANNED,
                    HybridPickingOrderJob::STATE_OUTBOUND,
                    HybridPickingOrderJob::STATE_COMPLETED,
                    HybridPickingOrderJob::STATE_MANUAL_SORTED,
                    HybridPickingOrderJob::STATE_DESTROYED,
                    HybridPickingOrderJob::STATE_DELETED,
                ])
                ->count();

            if (0 == $notCompleteNum) {
                $this->hybrid_completed = true;
            } else {
                $this->hybrid_completed = false;
            }
            $this->save();
        }
        return $this->hybrid_completed;
    }

    public function createHybridPickingOrderJob($adminId)
    {
        $orderJobService = new OrderJobService();
        $toteService = new ToteService($orderJobService);
        $toteService->setWarehouse(Warehouse::find($this->warehouse_id));
        DB::transaction(function () use ($adminId, $toteService, $orderJobService) {
            /** @var OutboundOrder|BulkOutboundOrder $order */
            foreach ($this->orders as $order) {
                // 订单已删除则跳过创建作业
                if (null != $order->deleted_at) {
                    continue;
                }

                $singleUnit = 1 == $order->items->count() ? true : false;
                // 创建 orderJob
                /** @var HybridPickingOrderJob $orderJob */
                $orderJob = HybridPickingOrderJob::create([
                    'warehouse_id'  => $this->warehouse_id,
                    'batch_id'  => $this->id,
                    'admin_id'      => $adminId,
                    'state'         => HybridPickingOrderJob::STATE_CREATED,
                    'is_new_hold'   => false,
                    'job_date'      => \now(),
                    'job_method'    =>  $singleUnit ? HybridPickingOrderJob::JOB_METHOD_SINGLE : HybridPickingOrderJob::JOB_METHOD_STANDARD,
                    'job_priority'  => 0,
                    // 'job_priority_group'  => null,
                    'single_unit'   => $singleUnit,
                ]);

                // 构造 task 数据
                $tasks = [];
                /** @var OrderItem $item */
                foreach ($order->items as $item) {
                    $taskData = [
                        'warehouse_id'          => $this->warehouse_id,   // 仓库id
                        'container_id'          => '',                                  // 储位id,根据不同发货区域的下架方案取值
                        'storage_area'          => '',                                  // 储位区域 - 英文编号,根据不同发货区域的下架方案取值
                        'user_id'               => $adminId,                            // 用户（管理员）id
                        'commodity_id'          => $item->commodity_id,                 // 商品id
                        'orderable_id'          => $order->id,                          // 订单id
                        'orderable_type'        => $this->batchable_type,               // 订单类型(OutboundOrder/BulkOutboundOrder)
                        'order_sn'              => $order->orderId,
                        // 'order_line_id'         => '',                           // 任务相关的订单行号 sku 顺序
                        // 'order_task_id'         =>  '生成规则',                  // 与任务相关的订单任务标识符 - 自己生成 - 唯一 直接用 task 表主键id
                        'state'                 => HybridPickingOrderJobTask::STATE_CREATED,    // 任务状态
                        'cust_owner'            => 'ZIPTO',                             // 客户或客户标识符，固定值 ZIPTO
                        'site_id'               => $order->warehouse->code,             // 上架作业的站点标识 - 仓库英文编号
                        // 'task_status'           => '',                               // task 状态，回调时处理
                        'task_type'             => HybridPickingOrderJobTask::TASK_TYPE_PICK,   // 正在执行的任务类型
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
                        // 'exception_code'        => '',                                   // 拣选异常代码-回调时处理
                        // 'exception_reason'      => '',                                   // CODE为SHORT时额外参数-回调时处理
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

                    // 读出所有下架方案，构造 task 数据
                    // 读出下架方案
                    $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
                        ->where([
                            'source_id' => $order->id,
                            'commodity_id' => $item->commodity_id,
                            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                        ])
                        ->get();

                    // 一个储位一个task
                    $backLogTotalCount = 0;
                    /** @var WarehouseStorageCommodityBacklog $backLog */
                    foreach ($backLogs as $backLog) {
                        // 统计下架方案商品总数
                        $backLogTotalCount += $backLog->count;

                        // 储位是否存在
                        $index = null;
                        array_walk($tasks, function ($item, $key) use (&$index, $backLog) {
                            if ($item['task_location'] === $backLog->storage_area . '-' . $backLog->container_id) {
                                $index = $key;
                                return false;
                            }
                        });
                        // 存在则累加数量
                        if (null !== $index) {
                            $tasks[$index]['task_qty'] += $backLog->count;
                            continue;
                        }

                        $taskData['task_qty']       = $backLog->count;
                        $taskData['order_line_id']  = count($tasks) + 1;
                        $taskData['container_id']   = $backLog->container_id;
                        $taskData['storage_area']   = $backLog->storage_area;
                        $taskData['task_location']  = $backLog->storage_area . '-' . $backLog->container_id;
                        $tasks[] = $taskData;
                    }

                    // 单个 sku 但是商品数量大于 1 时，更新为 standard 模式
                    if ($orderJob->single_unit && $item->count > 1) {
                        $orderJob->single_unit = false;
                        $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                        $orderJob->save();
                    }
                }
                $orderJob->tasks()->createMany($tasks);
                // 计算拣货任务的料箱类型
                $orderJob->tote_type = $toteService->getToteTypeByOrderJob($orderJob);
                // 推送拣货任务到 redis 列表
                $orderJobService->addJob($orderJob);
                $orderJob->save();
            }

            // 更新该批次为混合拣货，是否已创建混合拣货作业为 true
            $this->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
            $this->hybrid_job_created = \true;
            $this->save();
        });

        // 创建新建作业 Event
        $hybridPickingOrderJobs = [];
        /** @var HybridPickingOrderJob $hybridPickingOrderJob */
        foreach ($this->hybridPickingOrderJobs as $hybridPickingOrderJob) {
            $hybridPickingOrderJobs[$hybridPickingOrderJob->id] = $hybridPickingOrderJob->newEvent();
        }

        // 如果批次对应的订单已经全部删除，检查批次的「是否完成混合拣货」
        if (0 == count($hybridPickingOrderJobs)) {
            $this->checkIsHybridCompleted();
        }
    }

    /**
     * 取消混合拣货作业
     * @param EloquentCollection $hybridPickingOrderJobs
     * @return void
     * @throws BindingResolutionException
     * @throws Exception
     * @throws LogInvalidArgumentException
     * @throws Throwable
     */
    public static function cancelHybridPicking(EloquentCollection $hybridPickingOrderJobs)
    {
        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($hybridPickingOrderJobs->first()->batch_id);
        DB::transaction(function () use ($hybridPickingOrderJobs) {
            /** @var HybridPickingOrderJob $hybridPickingOrderJob */
            foreach ($hybridPickingOrderJobs as $hybridPickingOrderJob) {
                $hybridPickingOrderJob->cancelEvent();
                $hybridPickingOrderJob->state = HybridPickingOrderJob::STATE_CANCELED;
                $hybridPickingOrderJob->save();

                // 释放料箱
                $hybridPickingOrderJob->releaseToteBin();

                // 取消子任务
                foreach ($hybridPickingOrderJob->tasks as $task) {
                    $task->state = HybridPickingOrderJobTask::STATE_CANCELED;
                    $task->save();

                    // 订单退回到「等待分拣」状态
                    /** @var OutboundOrder $outboundOrder */
                    $outboundOrder = $task->orderable;
                    if (OutboundOrder::STATE_SORTING == $outboundOrder->state) {
                        $outboundOrder->runEvent('cancel_sort');
                    }
                }
            }
        });

        // 检查作业所属批次的拣货作业是否全部完成
        $batchOutboundOrder->checkIsHybridCompleted();
    }
}
