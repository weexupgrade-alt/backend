<?php

namespace App\Models;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\External\Robot\RobotService;
use App\Services\Internal\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use App\Warehouse;
use Carbon\Carbon;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\InvalidArgumentException as LogInvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * App\Models\RobotOrderJob
 *
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\RobotOrderJobTask[] $tasks.
 * @property int $id
 * @property string $state
 * @property \App\Models\Robot $robot
 * @property \App\Models\RobotTote $tote
 * @property \App\Models\RobotToteBin $bin
 * @property \App\OutboundOrderPickingBatch $batchOutboundOrder
 * @package App\Models
 * @property int $warehouse_id 所属仓库编号
 * @property int $admin_id 操作人ID
 * @property int|null $robot_id 执行机器人ID
 * @property int|null $batch_id 拣货批次ID
 * @property int|null $tote_id 料箱ID
 * @property string $job_method 拣选方法
 * @property string $job_date 请求时间
 * @property int $job_priority 优先级
 * @property string|null $job_priority_group 优先级组
 * @property string|null $next_work_area 下一个工作区域
 * @property bool|null $single_unit 单个单位拣选
 * @property string|null $tote_sn 料箱编号
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property bool $is_new_hold 是否新建暂停状态的作业:默认否
 * @property string|null $robot_sn 执行机器人编号
 * @property int|null $bin_id 料格id
 * @property string|null $label_sn 料格编号
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read array $actions
 * @property-read bool $can_cancel
 * @property-read mixed $last_callback_event
 * @property-read mixed $last_request_event
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\RobotOrderJobPicking[] $picks
 * @property-read int|null $picks_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\RobotOrderJobTask[] $tasks
 * @property-read int|null $tasks_count
 */
class RobotOrderJob extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const STATE_CREATED = 'CREATED'; // 已创建
    public const STATE_SENDING = 'SENDING'; // 推送中
    public const STATE_REJECT = 'REJECT'; // 已拒绝
    public const STATE_ACCEPT = 'ACCEPT'; // 已接受
    public const STATE_PROCESSING = 'PROCESSING'; // 处理中
    public const STATE_HOLDING = 'HOLDING'; // 申请暂停中
    public const STATE_HOLD = 'HOLD'; // 已暂停
    public const STATE_HELD_RELEASING = 'HELD_RELEASING'; // 释放暂停中（恢复到 PROCESSING）
    public const STATE_CANCELING_FROM_ACCEPT = 'CANCELING_FROM_ACCEPT'; // 从 ACCEPT 状态取消中
    public const STATE_CANCELING_FROM_HOLD = 'CANCELING_FROM_HOLD'; // 从 HOLD 状态取消中
    public const STATE_CANCELING_FROM_PROCESSING = 'CANCELING_FROM_PROCESSING'; // 从 PROCESSING 取消中
    public const STATE_CANCELED = 'CANCELED'; // 已取消
    public const STATE_UPDATING = 'UPDATING'; // 更新中
    public const STATE_SORTED = 'SORTED'; // 已拣货
    public const STATE_SCANNED = 'SCANNED'; // 已扫描
    public const STATE_OUTBOUND = 'OUTBOUND'; // 已出库
    public const STATE_COMPLETED = 'COMPLETED'; // 已完成
    public const STATE_FAILED = 'FAILED'; // 失败
    public const STATE_DELETED = 'DELETED'; // 已删除
    public const STATE_MANUAL_SORTED = 'MANUAL_SORTED'; // 已人工分拣
    public const STATE_DESTROYED = 'DESTROYED'; // 已作废

    public const JOB_METHOD_STANDARD = 'STANDARD'; // 标准拣选
    public const JOB_METHOD_SINGLE = 'SINGLE'; // 单件拣选

    public const BTASK_CONCURRENCY = 50; // BTask 最大进程数
    public const MAX_RACK_CONTAINER_ID = 10500; // 机器人支持的最大储位流通区id
    public const MAX_STACK_CONTAINER_ID = 4000; // 机器人支持的最大密集区储位id

    // 因逻辑变动，不再使用下面的 REDIS KEY 锁
    // https://github.com/zipto/backend-app/issues/2800
    public const ROBOT_SCAN_ORDER_LOCK_CACHE_KEY = 'ROBOT_SCAN_OUTBOUNDORDER_'; // 机器人拣货扫描出库的锁
    public const ROBOT_SCAN_ORDER_LOCK_TTL = 604800; // 设置锁为7天锁定时间，方便排查已经锁了多久 7 * 24 * 60 * 60 = 604800

    protected $casts = [
        'single_unit' => 'bool',
        'is_new_hold' => 'bool',
    ];

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'robot_id',
        'robot_sn',
        'batch_id',
        'tote_id',
        'tote_sn',
        'bin_id',
        'label_sn',
        'state',
        'is_new_hold',
        'job_date',
        'job_method',
        'job_priority',
        'job_priority_group',
        'next_work_area',
        'single_unit',
    ];

    protected $appends = [
        'last_request_event',
        'last_callback_event',
        'can_cancel', // 是否可以取消作业
        'actions', // 可执行的操作
    ];
    // @codingStandardsIgnoreStart
    public static $callbackEventsMap = [
        'ACCEPT'                => '作业已接受',
        'REJECT'                => '作业被拒绝',
        'HOLDCOMPLETE'          => '作业暂停完成',
        'HOLDREJECT'            => '作业暂停被拒绝',
        'HOLDRELEASECOMPLETE'   => '作业释放暂停完成',
        'HOLDRELEASEREJECT'     => '作业释放暂停被拒绝',
        'CANCELCOMPLETE'        => '作业取消完成',
        'CANCELREJECT'          => '作业取消被拒绝',
        'UPDATECOMPLETE'        => '作业更新完成',
        'UPDATEREJECT'          => '作业更新被拒绝',
        'TOTEINDUCT'            => '放置料箱',
        'PICK'                  => '拣选',
        'PICKCOMPLETE'          => '拣选完成',
        'TOTEMOVE'              => '料箱移动',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_SENDING,
            self::STATE_REJECT,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
            self::STATE_HOLDING,
            self::STATE_HOLD,
            self::STATE_HELD_RELEASING,
            self::STATE_SORTED,
            self::STATE_SCANNED,
            self::STATE_OUTBOUND,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_CANCELING_FROM_ACCEPT,
            self::STATE_CANCELING_FROM_HOLD,
            self::STATE_CANCELING_FROM_PROCESSING,
            self::STATE_CANCELED,
            self::STATE_UPDATING,
            self::STATE_DELETED,
            self::STATE_MANUAL_SORTED,
            self::STATE_DESTROYED,
        ];
    }

    public static function getJobMethods()
    {
        return [
            self::JOB_METHOD_STANDARD,
            self::JOB_METHOD_SINGLE,
        ];
    }

    protected static function booted()
    {
        static::creating(
            function ($model) {
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::find($model->warehouse_id);
                if (!$warehouse->has_robot_service) {
                    throw new LogicException(Helper::trans('robot-order-job.booted.robot-service-not-supported'));
                }
            }
        );

        self::deleting(function (RobotOrderJob $model) {
            // 将 job 更新已删除状态
            $model->state = self::STATE_DELETED;
            $model->save();
        });
    }

    /**
     * 获取作业的 actions
     * @return array
     */
    public function getActionsAttribute(): array
    {
        // view-tasks 查看子任务
        // view-logs 查看作业日志
        // resend 重新推送
        // cancel 终止拣货
        // hold 暂停分拣
        // release 释放已暂停分拣

        // 拣货失败作业
        // finish 完成分拣
        // destory 作废

        return $this->getAdminActions();
    }

    /**
     * 判断作业是否拣货失败
     */
    public function isJobPickFailed(): bool
    {
        return in_array($this->state, [
            static::STATE_FAILED,
            static::STATE_DESTROYED,
            static::STATE_MANUAL_SORTED
        ]);
    }

    /**
     * 获取作业的 admin actions
     * @return array
     */
    protected function getAdminActions(): array
    {
        $actions = ['view-tasks', 'view-logs'];

        if ($this->isJobPickFailed()) { //拣货失败
            if ($this->state == static::STATE_FAILED) {
                $actions = array_merge($actions, ['finish', 'destory']);
            }
            return $actions;
        }

        if ($this->state == static::STATE_SENDING) {
            $actions = array_merge($actions, ['resend']);
        }

        if ($this->state == static::STATE_HOLD) {
            $actions = array_merge($actions, ['release']);
        }

        if ($this->state == static::STATE_PROCESSING) {
            $actions = array_merge($actions, ['hold']);
        }

        if ($this->can_cancel) {
            $actions = array_merge($actions, ['cancel']);
        }

        return $actions;
    }

    /**
     * 拣货类型为机器人时，判断储位 id 是否在允许的范围之内
     * @param BulkOutboundOrder|OutboundOrder $order
     * @param int $commodityId
     * @param string $storageArea
     * @throws LogicException
     */
    public static function checkStorageAvailable(BulkOutboundOrder|OutboundOrder $order, int $commodityId, string $storageArea)
    {
        Helper::writeLog('outbound-orders-check-robot-pickable', $order->orderId . "\n{$commodityId}\n产品发货区域：" . $storageArea);

        // 读出下架方案
        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
            ->where([
                'source_id'     => $order->id,
                'commodity_id'  => $commodityId,
                'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            ])
            ->get();

        foreach ($backLogs as $backLog) {
            Helper::writeLog(
                'outbound-orders-check-robot-pickable',
                $order->orderId . "\n{$commodityId}\n储位编号：" . $backLog->container_id . "\n下架方案发货区域：" . $backLog->storage_area
            );
            // 流通区：储位id > RobotOrderJob::MAX_RACK_CONTAINER_ID 的不能创建机器人拣货批次
            if (Warehouse::AREA_RACK == $backLog->storage_area && $backLog->container_id > RobotOrderJob::MAX_RACK_CONTAINER_ID) {
                    throw new LogicException(Helper::trans('robot-order-job.check-storage-available.rack-container-exceeded', [
                        'orderId' => $order->orderId,
                        'SKU' => $backLog->commodity->SKU,
                        'containerId' => $backLog->container_id,
                        'maxContainerId' => RobotOrderJob::MAX_RACK_CONTAINER_ID
                    ]));
            }
            // 密集区：储位id > RobotOrderJob::MAX_STACK_CONTAINER_ID 的不能创建机器人拣货批次
            if (Warehouse::AREA_STACK == $backLog->storage_area && $backLog->container_id > RobotOrderJob::MAX_STACK_CONTAINER_ID) {
                    throw new LogicException(Helper::trans('robot-order-job.check-storage-available.stack-container-exceeded', [
                        'orderId' => $order->orderId,
                        'SKU' => $backLog->commodity->SKU,
                        'containerId' => $backLog->container_id,
                        'maxContainerId' => RobotOrderJob::MAX_STACK_CONTAINER_ID
                    ]));
            }
        }
    }

    /**
     * 获取最后的请求事件
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function getLastRequestEventAttribute()
    {
        $robotEventLog = RobotEventLog::query()
            ->where('jobable_type', RobotOrderJob::class)
            ->where('jobable_id', $this->id)
            ->where('originator', 'ZIPTO')
            ->orderByDesc('created_at')
            ->first();

        return $robotEventLog->event_result ?? '';
    }

    /**
     * 获取最后的回调事件
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function getLastCallbackEventAttribute()
    {
        $robotEventLog = RobotEventLog::query()
            ->where('jobable_type', RobotOrderJob::class)
            ->where('jobable_id', $this->id)
            ->where(function (Builder $query) {
                $query->whereNull('request_id')
                    ->orWhere('request_id', '');
            })
            ->where('originator', 'LOCUS')
            ->orderByDesc('created_at')
            //解决同时间排序问题，所以加上id字段
            ->orderByDesc('id')
            ->first();

        return $robotEventLog->event_result ?? '';
    }

    /**
     * 判断订单是否可以取消
     * @return boolean
     * @throws InvalidArgumentException
     */
    public function getCanCancelAttribute()
    {
        if (
            !\in_array(
                $this->state,
                [RobotOrderJob::STATE_HOLD, RobotOrderJob::STATE_PROCESSING, RobotOrderJob::STATE_ACCEPT]
            )
            || $this->picks->count() > 0
        ) {
            return false;
        }

        return true;
    }

    /**
     * 所属拣货批次
     * @return BelongsTo
     */
    public function batchOutboundOrder()
    {
        return $this->belongsTo(OutboundOrderPickingBatch::class, 'batch_id');
    }

    /**
     * 机器人任务列表
     * @return HasMany
     */
    public function tasks()
    {
        return $this->hasMany(RobotOrderJobTask::class, 'job_id')->withTrashed();
    }

    /**
     * 机器人任务拣选列表
     * @return HasMany
     */
    public function picks()
    {
        return $this->hasMany(RobotOrderJobPicking::class, 'job_id')->withTrashed();
    }

    public function tote()
    {
        return $this->belongsTo(RobotTote::class, 'tote_id');
    }

    public function bin()
    {
        return $this->belongsTo(RobotToteBin::class, 'bin_id');
    }

    public function robot()
    {
        return $this->belongsTo(Robot::class, 'robot_id');
    }

    /**
     * 新建作业 Event
     * @return mixed robotEventLogId
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function newEvent()
    {
        $orderJobData = [
            'EventType' => $this->is_new_hold ? 'NEWHOLD' : 'NEW',
            'JobId' => $this->id,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
            'SingleUnit' => $this->single_unit ? 'true' : 'false',
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 循环接收到的 tasks 进行组装
        $orderJobData['JobTasks']['OrderJobTask'] = self::formatTaskData($this);
        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 暂停作业 Event
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function holdEvent()
    {
        $orderJobData = [
            'EventType' => 'HOLD',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
        ];

        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 释放暂停作业 Event
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function holdReleaseEvent()
    {
        $orderJobData = [
            'EventType' => 'HOLDRELEASE',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
        ];

        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 取消作业 Event
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function cancelEvent()
    {
        $orderJobData = [
            'EventType' => 'CANCEL',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
        ];

        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 更新作业 Event
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function updateEvent()
    {
        $orderJobData = [
            'EventType' => 'UPDATE',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
            'SingleUnit' => $this->single_unit ? 'true' : 'false',
        ];

        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 料箱重复 Event
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function dupToteEvent()
    {
        $orderJobData = [
            'EventType' => 'DUPTOTE',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => RobotService::createRequestId(),
            'SingleUnit' => $this->single_unit ? 'true' : 'false',
        ];
        return RobotService::createEventLog($orderJobData, 'orderJob');
    }

    /**
     * 格式化 task 数据
     * @param RobotOrderJob $orderJob
     * @return array
     */
    private static function formatTaskData(RobotOrderJob $orderJob): array
    {
        $orderJobTasks = [];
        foreach ($orderJob->tasks as $orderJobTask) {
            $orderJobTasks[] = [
                'JobTaskId' => $orderJobTask->id,
                'OrderId' => $orderJobTask->order_sn,
                'OrderLineId' => $orderJobTask->order_line_id,
                'OrderTaskId' => $orderJobTask->order_task_id,
                'CustOwner' => $orderJobTask->cust_owner, // 固定值 zipto
                'SiteId' => $orderJobTask->site_id,
                'TaskType' => $orderJobTask->task_type,
                // 'TaskSequence' => '',
                // 'TaskSubSequence' => '',
                // 'TaskTravelPriority' => '',
                'TaskLocation' => $orderJobTask->task_location,
                // 'TaskZone' => '',
                // 'TaskWorkArea' => '',
                'TaskQty' => $orderJobTask->task_qty,
                'ItemNo' => $orderJobTask->item_no,
                'ItemUPC' => $orderJobTask->item_upc,
                'ItemDesc' => $orderJobTask->item_desc,
                // 'ItemStyle' => '',
                // 'ItemColor' => '',
                // 'ItemSize' => '',
                'ItemLength' => $orderJobTask->item_length,
                'ItemWidth' => $orderJobTask->item_width,
                'ItemHeight' => $orderJobTask->item_height,
                'ItemWeight' => $orderJobTask->item_weight,
                'ItemImageUrl' => $orderJobTask->item_image_url,
            ];
        }
        return $orderJobTasks;
    }

    /**
     * 机器人作业回调
     * @param array $requestData
     * @return void
     */
    public function robotCallback(array $requestData, RobotEventLog $robotEventLog)
    {
        // 拣货作业回调
        $orderJob = $this;

        switch ($requestData['EventType']) {
            case 'ACCEPT':
                // 作业被接受
                if (RobotOrderJob::STATE_SENDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        // 如果是 newHold 状态从 holding 改为 hold，否则从 sending 改为 accept
                        $orderJob->state = $orderJob->is_new_hold
                            ? RobotOrderJob::STATE_HOLD
                            : RobotOrderJob::STATE_ACCEPT;
                        $orderJob->save();

                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJob::STATE_HOLD == $orderJob->is_new_hold
                                ? RobotOrderJobTask::STATE_HOLD
                                : RobotOrderJobTask::STATE_CREATED;
                            $task->save();
                        }
                    });
                }
                break;
            case 'REJECT':
                // 作业被拒绝
                if (RobotOrderJob::STATE_SENDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_REJECT;
                        $orderJob->save();
                    });
                }
                break;
            case 'HOLDCOMPLETE':
                // 暂停完成
                if (RobotOrderJob::STATE_HOLDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_HOLD;
                        $orderJob->save();

                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJobTask::STATE_HOLD;
                            $task->save();
                        }
                    });
                }
                break;
            case 'HOLDREJECT':
                // 暂停被拒绝，从 HOLDING 退回 PROCESSING
                if (RobotOrderJob::STATE_HOLDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'HOLDRELEASECOMPLETE':
                // 释放暂停完成，从 HELD_RELEASING 变为 PROCESSING
                if (RobotOrderJob::STATE_HELD_RELEASING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJobTask::STATE_PROCESSING;
                            $task->save();
                        }
                    });
                }
                break;
            case 'HOLDRELEASEREJECT':
                // 释放暂停被拒绝，从 HELD_RELEASING 变为 HOLD
                if (RobotOrderJob::STATE_HELD_RELEASING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_HOLD;
                        $orderJob->save();
                    });
                }
                break;
            case 'CANCELCOMPLETE':
                // 只要收到 CANCELCOMPLETE 则取消对应机器人作业
                DB::transaction(function () use ($orderJob, $requestData) {
                    $orderJob->state = RobotOrderJob::STATE_CANCELED;
                    $orderJob->save();
                    /** @var RobotOrderJobTask $task */
                    foreach ($orderJob->tasks as $task) {
                        $task->state = RobotOrderJobTask::STATE_CANCELED;
                        $task->save();

                        // 订单退回到「等待分拣」状态
                        /** @var OutboundOrder $outboundOrder */
                        $outboundOrder = $task->orderable;
                        self::processOutboundOrder($outboundOrder, 'cancel_sort', $requestData);
                    }
                });

                // 检查作业所属批次的拣货作业是否全部完成
                /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($orderJob->batch_id);
                $batchOutboundOrder->checkIsRobotCompleted();
                break;
            case 'CANCELREJECT':
                // 取消被拒绝，从 CANCELING_FROM_HOLD 变为 HOLD
                // 或者从 CANCELING_FROM_PROCESSING 变为 PROCESSING
                if (RobotOrderJob::STATE_CANCELING_FROM_HOLD == $orderJob->state) {
                    $orderJob->state = RobotOrderJob::STATE_HOLD;
                } elseif (RobotOrderJob::STATE_CANCELING_FROM_PROCESSING == $orderJob->state) {
                    $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                } elseif (RobotOrderJob::STATE_CANCELING_FROM_ACCEPT == $orderJob->state) {
                    $orderJob->state = RobotOrderJob::STATE_ACCEPT;
                }
                DB::transaction(function () use ($orderJob) {
                    $orderJob->save();
                });
                break;
            case 'UPDATECOMPLETE':
                // 更新完成，从 UPDATING 变为 PROCESSING
                if (RobotOrderJob::STATE_UPDATING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'UPDATEREJECT':
                // 更新完成，从 UPDATING 变为 PROCESSING
                if (RobotOrderJob::STATE_UPDATING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'TOTEINDUCT':
                // 料箱放置，判断料箱是否重复，是则通知 locus
                // 查询料格是否存在
                $toteBin = RobotToteBin::query()
                    ->where('label_sn', $requestData['ToteId'])
                    ->first();

                // 料箱-料格不存在
                if (!$toteBin) {
                    self::handleErrorMsg(
                        '机器人 orderJobResult 回调异常：料箱不存在',
                        $requestData,
                        RobotEventLog::EXCEPTION_TOTE_NOT_FOUND,
                        $robotEventLog,
                        true
                    );
                }

                $robot = Robot::query()
                    ->where('robot_sn', $requestData['JobRobot'])
                    ->first();

                // 机器人不存在
                // if (!$robot) {
                //     self::handleErrorMsg(
                //         '机器人 orderJobResult 回调异常：机器人不存在',
                //         $requestData,
                //         RobotEventLog::EXCEPTION_JOB_NOT_FOUND,
                //         $robotEventLog,
                //         true
                //     );
                // }

                // 被占用且当前作业不是 single_unit 类型 则通知 locus 料箱重复
                // 暂时去掉料箱重复的逻辑
                // if ($toteBin->occupied && !$orderJob->single_unit) {
                    // self::handleErrorMsg(
                    //     '机器人 orderJobResult 回调异常：料箱重复',
                    //     $requestData,
                    //     RobotEventLog::EXCEPTION_DUP_TOTE,
                    //     $robotEventLog
                    // );

                    // $requestRobotEventLog = RobotEventLog::query()->find($orderJob->dupToteEvent());
                    // $robotOrderJobService = new RobotOrderJobService();
                    // $robotOrderJobService->sendToRobot($requestRobotEventLog);
                // 未占用，占用料箱
                // } else {
                    DB::transaction(function () use ($orderJob, $toteBin, $robot, $requestData) {
                        // 占用料箱-料格
                        $toteBin->occupied = true;
                        $toteBin->save();

                        // 更新作业
                        $orderJob->robot_id = $robot->id ?? null;
                        $orderJob->robot_sn = $requestData['JobRobot'];
                        $orderJob->tote_id = $toteBin->tote->id;
                        $orderJob->tote_sn = $toteBin->tote->tote_sn;
                        $orderJob->bin_id = $toteBin->id;
                        $orderJob->label_sn = $toteBin->label_sn;
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();

                        // 更新任务状态
                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            if (RobotOrderJobTask::STATE_CREATED == $task->state) {
                                $task->state = RobotOrderJobTask::STATE_PROCESSING;
                                $task->save();
                            }
                        }
                    });
                // }
                break;
            case 'PICK':
                // 拣选结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // 一维数组转二维
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }
                DB::transaction(function () use ($tasks, $robotEventLog, $requestData) {
                    foreach ($tasks as $task) {
                        $robotOrderJobTask = RobotOrderJobTask::query()
                            ->withTrashed()
                            ->where('id', $task['JobTaskId'])
                            ->first();

                        // 查询料格是否存在
                        $toteBin = RobotToteBin::query()
                            ->where('label_sn', $requestData['ToteId'])
                            ->first();

                        // 插入 pick 记录
                        $robotOrderJobTask->picks()->create([
                            'job_id'        => $robotOrderJobTask->job_id,
                            'eventlog_id'   => $robotEventLog->id,
                            'tote_id'       => $toteBin->tote->id,
                            'tote_sn'       => $toteBin->tote->tote_sn,
                            'bin_id'        => $toteBin->id,
                            'label_sn'      => $toteBin->label_sn,
                            'task_qty'      => $task['TaskQty'],
                            'exec_qty'      => $task['ExecQty'],
                            'exec_user'     => $task['ExecUser'],
                            'exec_date'     => $task['ExecDate'],
                            'exec_robot'    => $task['ExecRobot'],
                            'task_location' => $task['TaskLocation'],
                            'execption_code'    => $task['ExceptionCode'] ?? null,
                            'execption_reason'  => $task['ExceptionReason'] ?? null,
                        ]);

                        // 如果未拣够，累加已拣数量
                        if ($robotOrderJobTask->exec_qty < $robotOrderJobTask->task_qty) {
                            $robotOrderJobTask->exec_qty += $task['ExecQty'];
                        } else {
                            Feishu::sendNotifyText(
                                '机器人 orderJobResult 回调异常：'
                                . \PHP_EOL . 'PICK 回调重复，请检查'
                                . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                Feishu::LEVEL_WARN,
                                [Feishu::TAG_ROBOT]
                            );
                        }

                        // 更新 jobTask
                        $robotOrderJobTask->exec_user = $task['ExecUser'];
                        $robotOrderJobTask->exec_date = $task['ExecDate'];
                        $robotOrderJobTask->exec_robot = $task['ExecRobot'];

                        // 异常标记失败
                        if (
                            (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                            && ($task['ExecQty'] != $robotOrderJobTask->task_qty)
                        ) {
                            !empty($task['ExceptionCode']) && $robotOrderJobTask->execption_code = $task['ExceptionCode'];
                            !empty($task['ExceptionReason']) && $robotOrderJobTask->execption_reason = $task['ExceptionReason'];

                            // 不是 TOTEFULL 标记失败
                            if (RobotOrderJobTask::EXCEPTION_CODE_TOTEFULL != $task['ExceptionCode']) {
                                $robotOrderJobTask->state = RobotOrderJobTask::STATE_FAILED;
                            }
                            // SHORT 标记对应的出库单拣货失败
                            if (RobotOrderJobTask::EXCEPTION_CODE_SHORT == $task['ExceptionCode']) {
                                /** @var OutboundOrder|BulkOutboundOrder $outboundOrder */
                                $outboundOrder = $robotOrderJobTask->orderable;
                                $outboundOrder->robot_pick_failed_at = Carbon::now();
                                $outboundOrder->save();
                            }
                        }

                        $robotOrderJobTask->save();
                    }
                });
                break;
            case 'PICKCOMPLETE':
                // 拣选完成结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // 一维数组转二维
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }
                DB::transaction(function () use ($tasks, $orderJob, $requestData) {
                    $exceptionCount = 0;
                    $hasToteFullException = false;
                    foreach ($tasks as $task) {
                        // 只处理 PICK 类型的 task 回调
                        if (RobotOrderJobTask::TASK_TYPE_PICK == $task['TaskType']) {
                            $robotOrderJobTask = RobotOrderJobTask::query()
                                ->withTrashed()
                                ->where('id', $task['JobTaskId'])
                                ->first();

                            // 异常标记失败
                            if (
                                (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                                && ($task['ExecQty'] != $robotOrderJobTask->task_qty)
                            ) {
                                !empty($task['ExceptionCode']) && $robotOrderJobTask->execption_code = $task['ExceptionCode'];
                                !empty($task['ExceptionReason']) && $robotOrderJobTask->execption_reason = $task['ExceptionReason'];
                                $exceptionCount++;

                                // 标记 toteFull
                                if (!empty($task['ExceptionCode']) && RobotOrderJobTask::EXCEPTION_CODE_TOTEFULL == $task['ExceptionCode']) {
                                    $hasToteFullException = true;
                                }

                                // SHORT & TOTEFULL 以外的异常推送飞书
                                if (
                                    !empty($task['ExceptionCode'])
                                    && !in_array($task['ExceptionCode'], [
                                        RobotOrderJobTask::EXCEPTION_CODE_SHORT,
                                        RobotOrderJobTask::EXCEPTION_CODE_TOTEFULL,
                                    ])
                                ) {
                                    Feishu::sendNotifyText(
                                        '机器人 orderJobResult 回调异常：'
                                        . \PHP_EOL . '拣选数量' . $task['ExecQty'] . '与任务数量' . $robotOrderJobTask->task_qty . '不一致。'
                                        . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                        Feishu::LEVEL_ERROR,
                                        [Feishu::TAG_ROBOT]
                                    );
                                }

                            // 无异常
                            } else {
                                // 检查 task 数量是否拣够
                                if ($robotOrderJobTask->task_qty == $robotOrderJobTask->exec_qty) {
                                    $robotOrderJobTask->state = RobotOrderJobTask::STATE_SORTED;
                                } else {
                                    Feishu::sendNotifyText(
                                        '机器人 orderJobResult 回调异常：'
                                        . \PHP_EOL . 'PICKCOMPLETE 拣选数量' . $task['ExecQty'] . '与 PICK 累计拣选数量' . $robotOrderJobTask->exec_qty . '不一致。'
                                        . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                        Feishu::LEVEL_ERROR,
                                        [Feishu::TAG_ROBOT]
                                    );
                                }
                            }
                            $robotOrderJobTask->save();
                        }
                    }

                    /** @var OutboundOrder|BulkOutboundOrder $outboundOrder */
                    $outboundOrder = $orderJob->tasks[0]->orderable;

                    // 全部完成
                    // 作业下属子任务是否全部完成
                    if (
                        0 == $orderJob->tasks()
                            ->where('state', '<>', RobotOrderJobTask::STATE_SORTED)
                            ->count()
                    ) {
                        $orderJob->state = RobotOrderJob::STATE_SORTED;
                        // 订单完成拣货
                        self::processOutboundOrder($outboundOrder, 'finish_sort', $requestData);

                        // 子任务已全部完成，还有异常，说明回调顺序错乱
                        if ($exceptionCount > 0) {
                            Feishu::sendNotifyText(
                                '机器人 orderJobResult 回调异常：'
                                . \PHP_EOL . 'PICKCOMPLETE 回调顺序错乱，请检查'
                                . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                Feishu::LEVEL_WARN,
                                [Feishu::TAG_ROBOT]
                            );
                        }
                    // 有未完成 task
                    } else {
                        // 没有「totefull」处理中的任务，肯定有失败的任务
                        if (!$hasToteFullException) {
                            // 有失败的任务，标记作业失败
                            $orderJob->state = RobotOrderJob::STATE_FAILED;
                            $orderJob->save();

                            // 作业下属子任务全部失败且 picks exec_qty 总和 = 0，则标记作业取消，并将作业订单退回到等待分拣状态
                            if (
                                0 == $orderJob->tasks()
                                    ->where('state', '<>', RobotOrderJobTask::STATE_FAILED)
                                    ->count()
                                && 0 == $orderJob->picks()->sum('exec_qty')
                            ) {
                                // 标记因为取消，订单退回到等待分拣状态
                                $orderJob->state = RobotOrderJob::STATE_CANCELED;
                                self::processOutboundOrder($outboundOrder, 'cancel_sort', $requestData);
                            }
                        }
                    }
                    $orderJob->save();

                    // 作业结束释放料箱-料格
                    $orderJob->releaseToteBin();

                    return [
                        'exceptionCount'        => $exceptionCount,
                        'hasToteFullException'  => $hasToteFullException,
                    ];
                });

                // 检查作业所属批次的拣货作业是否全部完成
                /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($orderJob->batch_id);
                $batchOutboundOrder->checkIsRobotCompleted();

                break;
            case 'TOTEMOVE':
                // 料箱移动更新料箱当前所在的机器人
                $robot = Robot::query()
                    ->where('robot_sn', $requestData['JobRobot'])
                    ->first();

                // 机器人不存在
                // if (!$robot) {
                //     self::handleErrorMsg(
                //         '机器人 orderJobResult 回调异常：机器人不存在',
                //         $requestData,
                //         RobotEventLog::EXCEPTION_JOB_NOT_FOUND,
                //         $robotEventLog,
                //         true
                //     );
                // }

                DB::transaction(function () use ($orderJob, $robot, $requestData) {
                    // 更新作业
                    $orderJob->robot_id = $robot->id ?? null;
                    $orderJob->robot_sn = $requestData['JobRobot'];
                    $orderJob->save();
                });
                break;
            default:
                self::handleErrorMsg(
                    '机器人 orderJobResult 回调异常：未知的 EventType - ' . $requestData['EventType'],
                    $requestData,
                    RobotEventLog::EXCEPTION_UNKNOWN_EVENT,
                    $robotEventLog
                );

                break;
        }
    }

    /**
     * 释放料箱-料格
     * @return void
     * @throws RuntimeException
     * @throws InvalidCastException
     */
    public function releaseToteBin()
    {
        if ($this->bin) { /** @phpstan-ignore-line */
            $this->bin->occupied = false;
            $this->bin->save();
        }
    }
    /**
     * 检查作业所属批次的拣货任务是否全部符合状态，并切换作业自身状态
     */
    private function checkTaskStateAndSave($subState, $selfState)
    {
        if (0 == $this->tasks()->where('state', '<>', $subState)->count()) {
            $this->state = $selfState;
            $this->save();
        }
    }
    /**
     * 检查作业所属批次的拣货任务是否全部扫描完成
     */
    public function checkTaskScaned()
    {
        $this->checkTaskStateAndSave(RobotOrderJobTask::STATE_SCANNED, self::STATE_SCANNED);
    }
    /**
     * 检查作业所属批次的拣货任务是否全部出库完成
     */
    public function checkTaskOutbounded()
    {
        $this->checkTaskStateAndSave(RobotOrderJobTask::STATE_OUTBOUND, self::STATE_OUTBOUND);
    }
    /**
     * 检查作业所属批次的拣货任务是否全部完成
     */
    public function checkTaskCompleted()
    {
        $this->checkTaskStateAndSave(RobotOrderJobTask::STATE_COMPLETED, self::STATE_COMPLETED);
    }

    /**
     * pickcomplete 以后订单后续处理逻辑
     * @param OutboundOrder|BulkOutboundOrder $outboundOrder
     * @param string $event
     * @param mixed $requestData
     * @return void
     * @throws BindingResolutionException
     * @throws LogInvalidArgumentException
     * @throws Throwable
     * @throws InvalidArgumentException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws GuzzleException
     * @throws LogicException
     */
    public static function processOutboundOrder(OutboundOrder|BulkOutboundOrder $outboundOrder, string $event, $requestData)
    {
        // 如果订单已删除则发送飞书通知 warn
        if (null != $outboundOrder->deleted_at) {
            Feishu::sendNotifyText(
                '机器人 orderJobResult 回调异常：'
                . \PHP_EOL . '订单-' . $outboundOrder->orderId . '-已删除'
                . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES)
            );
        } else {
        // 未删除则进行后续操作
            // 取消分拣
            if ('cancel_sort' == $event && OutboundOrder::STATE_SORTING == $outboundOrder->state) {
                $outboundOrder->runEvent('cancel_sort');
            }

            // 完成分拣
            if ('finish_sort' == $event && !$outboundOrder->hasSorted()) {
                $outboundOrder->runEvent('finish_sort');
            }
        }
    }

    /**
     * 处理回调错误信息
     * @param string $errorMsg
     * @param array $requestData
     * @param string $exceptionCode
     * @param RobotEventLog $robotEventLog
     * @param bool $throw
     * @return void
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws Exception
     * @throws BindingResolutionException
     * @throws LogInvalidArgumentException
     * @throws Throwable
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws GuzzleException
     */
    public static function handleErrorMsg(string $errorMsg, array $requestData, string $exceptionCode, RobotEventLog $robotEventLog, bool $throw = false)
    {
        // 更新 robotEventLog
        $robotEventLog->is_exception = true;
        $robotEventLog->exception_code = $exceptionCode;
        $robotEventLog->exception_reason = $errorMsg;
        $robotEventLog->event_result .= '-异常';
        $robotEventLog->save();

        $errorMsg .= \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);

        // 抛出错误
        if ($throw) {
            throw new Exception($errorMsg);
        } else {
            // 直接推送飞书
            Feishu::sendNotifyText($errorMsg, Feishu::LEVEL_ERROR, [
                Feishu::TAG_ROBOT,
            ]);
        }
    }
}
