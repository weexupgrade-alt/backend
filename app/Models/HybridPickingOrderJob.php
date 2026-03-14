<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Models\HybridPickingWallCell;
use App\Services\HybridPicking\OrderJobService;
use App\Services\Internal\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HybridPickingTrait;
use Carbon\Carbon;
use App\Warehouse;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Container\BindingResolutionException;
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
use App\Helper;

/**
 * App\Models\HybridPickingOrderJob
 *
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\HybridPickingOrderJobTask[] $tasks.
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
 * @property string|null $tote_type 料格类型
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read array $actions
 * @property-read bool $can_cancel
 * @property-read mixed $last_callback_event
 * @property-read mixed $last_request_event
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\HybridPickingOrderJobPicking[] $picks
 * @property-read int|null $picks_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\HybridPickingOrderJobTask[] $tasks
 * @property-read int|null $tasks_count
 * @property int|null $picking_batch_id 拣货批次ID
 */
class HybridPickingOrderJob extends Model implements Auditable
{
    // @codingStandardsIgnoreStart
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;
    use HybridPickingTrait;

    public const STATE_WAITING_FOR_PICKING = 'WAITING_FOR_PICKING'; // 等待拣货
    public const STATE_PICKING = 'PICKING'; // 拣货中
    public const STATE_CANCELED = 'CANCELED'; // 已取消
    public const STATE_WAITING_FOR_OUTBOUND = 'WAITING_FOR_OUTBOUND'; // 等待出库
    public const STATE_WAITING_FOR_RESORT = 'WAITING_FOR_RESORT'; // 等待二次分拣
    public const STATE_RESORTING = 'RESORTING'; // 二次分拣中
    public const STATE_SCANNED = 'SCANNED'; // 已扫描
    public const STATE_OUTBOUND = 'OUTBOUND'; // 已出库
    public const STATE_COMPLETED = 'COMPLETED'; // 已完成
    public const STATE_WAITING_FOR_MANUAL = 'WAITING_FOR_MANUAL'; // 等待人工处理
    public const STATE_DELETED = 'DELETED'; // 已删除
    public const STATE_MANUAL_SORTED = 'MANUAL_SORTED'; // 已人工分拣
    public const STATE_DESTROYED = 'DESTROYED'; // 已作废

    public const JOB_METHOD_STANDARD = 'STANDARD'; // 标准拣选
    public const JOB_METHOD_SINGLE = 'SINGLE'; // 单件拣选
    public const BTASK_CONCURRENCY = 50; // BTask 最大进程数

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
        'human_state', // 可读的状态
    ];

    public static $callbackEventsMap = [
        'TOTEINDUCT'            => '放置料箱',
        'PICK'                  => '拣选',
        'PICKCOMPLETE'          => '拣选完成',
        'TOTEMOVE'              => '料箱移动',
    ];

    public static $callbackHumanStatesMap = [
        self::STATE_WAITING_FOR_PICKING => '等待拣货',
        self::STATE_PICKING => '拣货中',
        self::STATE_CANCELED => '已取消',
        self::STATE_WAITING_FOR_OUTBOUND => '等待出库',
        self::STATE_WAITING_FOR_RESORT => '等待二次分拣',
        self::STATE_RESORTING => '二次分拣中',
        self::STATE_SCANNED => '已扫描',
        self::STATE_OUTBOUND => '已出库',
        self::STATE_COMPLETED => '已完成',
        self::STATE_WAITING_FOR_MANUAL => '等待人工处理',
        self::STATE_DELETED => '已删除',
        self::STATE_MANUAL_SORTED => '已人工分拣',
        self::STATE_DESTROYED => '已作废',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_WAITING_FOR_PICKING,
            self::STATE_PICKING,
            self::STATE_WAITING_FOR_OUTBOUND,
            self::STATE_WAITING_FOR_RESORT,
            self::STATE_RESORTING,
            self::STATE_SCANNED,
            self::STATE_OUTBOUND,
            self::STATE_COMPLETED,
            self::STATE_WAITING_FOR_MANUAL,
            self::STATE_CANCELED,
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
        self::deleting(function (HybridPickingOrderJob $model) {
            // 将 job 更新已删除状态
            $model->state = self::STATE_DELETED;
            $model->save();
        });
    }

    /**
     * 获取作业的可读状态
     * @return string
     */
    public function getHumanStateAttribute(): string
    {
        // 由后端返回 key ，前端进行map 和翻译
        return $this->state ?? '';
    }

    /**
     * 获取作业的 actions
     * @return array
     */
    public function getActionsAttribute(): array
    {
        // view-tasks 查看子任务
        // view-logs 查看作业日志
        // cancel 终止拣货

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
            static::STATE_WAITING_FOR_MANUAL,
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

        if ($this->isJobPickFailed()) { // 拣货失败
            if ($this->state == static::STATE_WAITING_FOR_MANUAL) {
                $actions = array_merge($actions, ['finish', 'destory']);
            }
            return $actions;
        }

        if ($this->can_cancel) {
            $actions = array_merge($actions, ['cancel']);
        }

        return $actions;
    }

    /**
     * 获取最后的请求事件
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function getLastRequestEventAttribute()
    {
        $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::query()
            ->where('jobable_type', HybridPickingOrderJob::class)
            ->where('jobable_id', $this->id)
            ->where('originator', 'ZIPTO')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $hybridPickingOrderJobEventLog->event_result ?? $hybridPickingOrderJobEventLog->event_name ?? '';
    }

    /**
     * 获取最后回调事件
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function getLastCallbackEventAttribute()
    {
        $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::query()
            ->where('jobable_type', HybridPickingOrderJob::class)
            ->where('jobable_id', $this->id)
            ->where('originator', 'WAREHOUSE')
            ->orderByDesc('created_at')
            //解决同时间排序问题，所以加上id字段
            ->orderByDesc('id')
            ->first();

        return $hybridPickingOrderJobEventLog->event_result ?? $hybridPickingOrderJobEventLog->event_name ?? '';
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
                [HybridPickingOrderJob::STATE_PICKING]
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
     * 拣货作业子任务列表
     * @return HasMany
     */
    public function tasks()
    {
        return $this->hasMany(HybridPickingOrderJobTask::class, 'job_id')->withTrashed();
    }

    /**
     * 拣货作业子任务拣选列表
     * @return HasMany
     */
    public function picks()
    {
        return $this->hasMany(HybridPickingOrderJobPicking::class, 'job_id')->withTrashed();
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
     * @return mixed OutboundOrderJobEventLogId
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function newEvent()
    {
        $orderJobData = [
            'EventType' => $this->is_new_hold ? 'NEWHOLD' : 'NEW',
            'EventInfo' => '创建',
            'JobId' => $this->id,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'JobMethod' => $this->job_method,
            'RequestId' => self::createRequestId(),
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 循环接收到的 tasks 进行组装
        $orderJobData['JobTasks']['OrderJobTask'] = self::formatTaskData($this);
        return self::createEventLog($orderJobData);
    }

    public function resortEvent($resortBatchId)
    {
        $orderJobData = [
            'EventType' => 'RESORT',
            'EventInfo' => '开始二次分拣',
            'JobId' => $this->id,
            'JobStatus' => $this->state,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'ToteName' => $this->tote_sn,
            'WallCell' => $this->resort_wall_cell,
            'ResortBatchId' => $resortBatchId,
            'RequestId' => self::createRequestId(),
        ];

        return self::createEventLog($orderJobData);
    }

    public function outboundEvent()
    {
        $orderJobData = [
            'EventType' => 'OUTBOUND',
            'EventInfo' => '出库',
            'JobId' => $this->id,
            'JobStatus' => $this->state,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'ToteName' => $this->tote_sn,
            'WallCell' => $this->resort_wall_cell,
            'PostData' => request()->all(),
            'RequestId' => self::createRequestId(),
        ];

        return self::createEventLog($orderJobData);
    }

    public function scannedEvent()
    {
        $orderJobData = [
            'EventType' => 'SCANNED',
            'EventInfo' => '扫描',
            'JobId' => $this->id,
            'JobStatus' => $this->state,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'ToteName' => $this->tote_sn,
            'WallCell' => $this->resort_wall_cell,
            'Query' => request()->query(), // 这里可以根据实际情况传入一些查询参数，方便后续排查问题
            'RequestId' => self::createRequestId(),
        ];

        return self::createEventLog($orderJobData);
    }

    public function manualSortedEvent()
    {
        $orderJobData = [
            'EventType' => 'MANUAL_SORTED',
            'EventInfo' => '人工拣货',
            'JobId' => $this->id,
            'JobStatus' => $this->state,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'ToteName' => $this->tote_sn,
            'RequestId' => self::createRequestId(),
        ];

        return self::createEventLog($orderJobData);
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
            'EventInfo' => '终止拣货',
            'JobId' => $this->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'RequestId' => self::createRequestId(),
        ];
        $orderJobService = new OrderJobService();
        $orderJobService->setWarehouse(Warehouse::find($this->warehouse_id));
        $orderJobService->deleteJob($this);

        return self::createEventLog($orderJobData);
    }

    /**
     * 格式化 task 数据
     * @param HybridPickingOrderJob $orderJob
     * @return array
     */
    private static function formatTaskData(HybridPickingOrderJob $orderJob): array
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
     * 拣货作业事件更新
     * @param array $requestData
     * @return void
     */
    public function jobCallback(array $requestData, HybridPickingOrderJobEventLog $hybridPickingOrderJobEventLog)
    {
        // 拣货作业回调
        $orderJob = $this;
        Helper::writeLog('debug',$requestData);
        switch ($requestData['EventType']) {
            case 'TOTEINDUCT':
                // 料箱放置
                // 查询料格是否存在
                $toteBin = RobotToteBin::query()
                    ->where('label_sn', $requestData['ToteId'])
                    ->first();

                // 料箱-料格不存在
                if (!$toteBin) {
                    self::handleErrorMsg(
                        '混合拣货回调异常：料箱不存在',
                        $requestData,
                        HybridPickingOrderJobEventLog::EXCEPTION_TOTE_NOT_FOUND,
                        $hybridPickingOrderJobEventLog,
                        true
                    );
                }

                DB::transaction(function () use ($orderJob, $toteBin) {
                    // 占用料箱-料格
                    $toteBin->occupied = true;
                    $toteBin->save();

                    // 更新作业
                    $orderJob->robot_id =  null;
                    $orderJob->robot_sn = null;
                    $orderJob->tote_id = $toteBin->tote->id;
                    $orderJob->tote_sn = $toteBin->tote->tote_sn;
                    $orderJob->bin_id = $toteBin->id;
                    $orderJob->label_sn = $toteBin->label_sn;
                    $orderJob->state = HybridPickingOrderJob::STATE_PICKING;
                    $orderJob->save();

                    // 更新任务状态
                    /** @var HybridPickingOrderJobTask $task */
                    foreach ($orderJob->tasks as $task) {
                        if (HybridPickingOrderJobTask::STATE_CREATED == $task->state) {
                            $task->state = HybridPickingOrderJobTask::STATE_PROCESSING;
                            $task->save();
                        }
                    }
                });

                break;
            case 'PICK':
                // 拣选完成结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // @wangdeer 一维数组转二维「机器人拣货，如果只有一个 task 就是一维数组，所以需要统一转换为二位数组」，「混合拣货暂时保留这个特性」
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }

                DB::transaction(function () use ($tasks, $requestData, $hybridPickingOrderJobEventLog) {
                    foreach ($tasks as $task) {
                        // 只处理 PICK 类型的 task 回调
                        if (HybridPickingOrderJobTask::TASK_TYPE_PICK == $task['TaskType']) {
                            $hybridPickingOrderJobTask = HybridPickingOrderJobTask::query()
                                ->withTrashed()
                                ->where('id', $task['JobTaskId'])
                                ->first();

                            // 查询料格是否存在
                            $toteBin = RobotToteBin::query()
                                ->where('label_sn', $requestData['ToteId'])
                                ->first();

                            // 插入 pick 记录
                            $hybridPickingOrderJobTask->picks()->create([
                                'job_id'        => $hybridPickingOrderJobTask->job_id,
                                'eventlog_id'   => $hybridPickingOrderJobEventLog->id,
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
                                'exception_code'    => $task['ExceptionCode'] ?? null,
                                'exception_reason'  => $task['ExceptionReason'] ?? null,
                            ]);

                            // 如果未拣够，累加已拣数量
                            if ($hybridPickingOrderJobTask->exec_qty < $hybridPickingOrderJobTask->task_qty) {
                                // 这里需要进行一个判断，由于单个任务可能已经完成过了，如果任务的状态已经完成，或者异常，则不在进行数量上面的处理
                                if (
                                    !in_array($hybridPickingOrderJobTask->state, [
                                        HybridPickingOrderJobTask::STATE_PICKED,
                                        HybridPickingOrderJobTask::STATE_FAILED
                                    ])
                                ) {
                                    $hybridPickingOrderJobTask->exec_qty += $task['ExecQty'];
                                }
                            } else {
                                Feishu::sendNotifyText(
                                    '混合拣货PICK回调异常：'
                                    . \PHP_EOL . '重复拣货，请检查'
                                    . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                    Feishu::LEVEL_WARN,
                                    [Feishu::TAG_HYBRID_PICKING]
                                );
                            }

                            // 更新 jobTask
                            $hybridPickingOrderJobTask->exec_user = $task['ExecUser'];
                            $hybridPickingOrderJobTask->exec_date = $task['ExecDate'];
                            $hybridPickingOrderJobTask->exec_robot = $task['ExecRobot'];

                            // 异常标记失败
                            if (
                                (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                                && ($task['ExecQty'] != $hybridPickingOrderJobTask->task_qty)
                            ) {
                                !empty($task['ExceptionCode']) && $hybridPickingOrderJobTask->exception_code = $task['ExceptionCode'];
                                !empty($task['ExceptionReason']) && $hybridPickingOrderJobTask->exception_reason = $task['ExceptionReason'];

                                if (!empty($task['ExceptionCode'])) {
                                    // 不是 TOTEFULL 标记失败
                                    if (HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL != $task['ExceptionCode']) {
                                        $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_FAILED;
                                    }

                                    // SHORT DAMAGED 标记对应的出库单拣货失败
                                    if (
                                        in_array($task['ExceptionCode'], [
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_SHORT,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_DAMAGED
                                        ])
                                    ) {
                                        /** @var OutboundOrder $outboundOrder */
                                        $outboundOrder = $hybridPickingOrderJobTask->orderable;
                                        $outboundOrder->pick_failed_at = Carbon::now();
                                        $outboundOrder->save();
                                    }

                                    // SHORT & DAMAGED & TOTEFULL 以外的异常推送飞书
                                    if (
                                        !in_array($task['ExceptionCode'], [
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_SHORT,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_DAMAGED,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL,
                                        ])
                                    ) {
                                        Feishu::sendNotifyText(
                                            '混合拣货PICK回调异常：'
                                            . \PHP_EOL . '未知的异常状态：' . $task['ExceptionCode']
                                            . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                            Feishu::LEVEL_ERROR,
                                            [Feishu::TAG_HYBRID_PICKING]
                                        );
                                    }
                                }
                                // 无异常
                            } else {
                                // 单次任务如果拣货成功， 在此处修改任务状态， 防止在最终完成的时候再次变动拣货数量。
                                // 检查 task 数量是否拣够
                                if ($hybridPickingOrderJobTask->task_qty == $hybridPickingOrderJobTask->exec_qty) {
                                    $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_PICKED;
                                } else {
                                    Feishu::sendNotifyText(
                                        '混合拣货回调异常：'
                                        . \PHP_EOL . 'PICK 拣选数量' . $task['ExecQty'] . '与累计拣选数量' . $hybridPickingOrderJobTask->exec_qty . '不一致。'
                                        . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                        Feishu::LEVEL_ERROR,
                                        [Feishu::TAG_HYBRID_PICKING]
                                    );
                                }
                            }
                            $hybridPickingOrderJobTask->save();
                        }
                    }
                });
                break;
            case 'PUT':
                // 拣选完成结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // @wangdeer 一维数组转二维「机器人拣货，如果只有一个 task 就是一维数组，所以需要统一转换为二位数组」，「混合拣货暂时保留这个特性」
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }

                DB::transaction(function () use ($tasks, $requestData, $orderJob) {
                    foreach ($tasks as $task) {
                        // 只处理 PICK 类型的 task 回调
                        if (HybridPickingOrderJobTask::TASK_TYPE_PICK == $task['TaskType']) {
                            $hybridPickingOrderJobTask = HybridPickingOrderJobTask::query()
                                ->withTrashed()
                                ->where('id', $task['JobTaskId'])
                                ->first();
                            if ( $hybridPickingOrderJobTask->state ==  HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
                            {
                                // 更新 jobTask
                                // 拣货数量一致， 标记为已拣货
                                $hybridPickingOrderJobTask->resort_qty += $task['ResortQty'];
                                if ($hybridPickingOrderJobTask->resort_qty == $hybridPickingOrderJobTask->exec_qty) {
                                    $hybridPickingOrderJobTask->resorted_at = Carbon::now();
                                    if ($hybridPickingOrderJobTask->task_qty == $hybridPickingOrderJobTask->exec_qty) {

                                        $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_SORTED;
                                    } else {
                                        $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_FAILED;
                                    }
                                }

                                $hybridPickingOrderJobTask->save();
                            }
                        }
                    }

                    /** @var OutboundOrder $outboundOrder */
                    $outboundOrder = $orderJob->tasks[0]->orderable;

                    // 全部完成
                    // 作业下属子任务是否全部完成
                    if (
                        0 == $orderJob->tasks()
                            ->where('state', '<>', HybridPickingOrderJobTask::STATE_SORTED)
                            ->count()
                    ) {
                        $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND;
                        // 订单完成拣货
                        self::processOutboundOrder($outboundOrder, 'finish_sort', $requestData);
                    } elseif (
                        // 没有处理中的任务，没有 pickcompleted 的任务，且有失败的任务时，作业标记为失败
                        0 == $orderJob->tasks()
                            ->whereIn('state', [HybridPickingOrderJobTask::STATE_PROCESSING, HybridPickingOrderJobTask::STATE_PICKCOMPLETED])
                            ->count()
                        && 0 != $orderJob->tasks()
                            ->where('state', HybridPickingOrderJobTask::STATE_FAILED)
                            ->count()
                    ) {
                        $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL;
                    }
                    $orderJob->save();

                    // 作业结束释放料箱-料格
                    $orderJob->releaseToteBin();
                });
                 // 检查作业所属批次的拣货作业是否全部完成
                /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($orderJob->batch_id);
                $batchOutboundOrder->checkIsHybridCompleted();
                break;
            case 'PICKCOMPLETE':
                // 拣选完成结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // @wangdeer 一维数组转二维「机器人拣货，如果只有一个 task 就是一维数组，所以需要统一转换为二位数组」，「混合拣货暂时保留这个特性」
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }

                DB::transaction(function () use ($tasks, $orderJob, $requestData, $hybridPickingOrderJobEventLog) {
                    $exceptionCount = 0;
                    $hasToteFullException = false;

                    foreach ($tasks as $task) {
                        // 只处理 PICK 类型的 task 回调
                        if (HybridPickingOrderJobTask::TASK_TYPE_PICK == $task['TaskType']) {
                            $hybridPickingOrderJobTask = HybridPickingOrderJobTask::query()
                                ->withTrashed()
                                ->with(['job'])
                                ->where('id', $task['JobTaskId'])
                                ->first();

                            // 查询料格是否存在
                            $toteBin = RobotToteBin::query()
                                ->where('label_sn', $requestData['ToteId'])
                                ->first();

                            // 插入 pick 记录， 如果任务已经提交过，完成了，那么不插入pick记录
                            if (
                                !in_array($hybridPickingOrderJobTask->state, [
                                    HybridPickingOrderJobTask::STATE_PICKED,
                                    HybridPickingOrderJobTask::STATE_SORTED,
                                    HybridPickingOrderJobTask::STATE_FAILED
                                ])
                            ) {
                                $hybridPickingOrderJobTask->picks()->create([
                                    'job_id'        => $hybridPickingOrderJobTask->job_id,
                                    'eventlog_id'   => $hybridPickingOrderJobEventLog->id,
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
                                    'exception_code'    => $task['ExceptionCode'] ?? null,
                                    'exception_reason'  => $task['ExceptionReason'] ?? null,
                                ]);
                            }

                            // 如果未拣够，累加已拣数量
                            if ($hybridPickingOrderJobTask->exec_qty < $hybridPickingOrderJobTask->task_qty) {
                                // 这里需要进行一个判断，由于单个任务可能已经完成过了，如果任务的状态已经完成，或者异常，则不在进行数量上面的处理
                                if (
                                    !in_array($hybridPickingOrderJobTask->state, [
                                        HybridPickingOrderJobTask::STATE_PICKED,
                                        HybridPickingOrderJobTask::STATE_SORTED,
                                        HybridPickingOrderJobTask::STATE_FAILED
                                    ])
                                ) {
                                    $hybridPickingOrderJobTask->exec_qty += $task['ExecQty'];
                                }
                            }

                            // 更新 jobTask
                            $hybridPickingOrderJobTask->exec_user = $task['ExecUser'];
                            $hybridPickingOrderJobTask->exec_date = $task['ExecDate'];
                            $hybridPickingOrderJobTask->exec_robot = $task['ExecRobot'];

                            // 异常标记失败
                            if (
                                (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                                && ($task['ExecQty'] != $hybridPickingOrderJobTask->task_qty)
                            ) {
                                !empty($task['ExceptionCode']) && $hybridPickingOrderJobTask->exception_code = $task['ExceptionCode'];
                                !empty($task['ExceptionReason']) && $hybridPickingOrderJobTask->exception_reason = $task['ExceptionReason'];

                                $exceptionCount++;

                                if (!empty($task['ExceptionCode'])) {
                                    // 标记 toteFull
                                    if (HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL == $task['ExceptionCode']) {
                                        $hasToteFullException = true;
                                    }

                                    // 不是 TOTEFULL 标记失败
                                    if (HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL != $task['ExceptionCode']) {
                                            $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_FAILED;
                                    }

                                    // SHORT DAMAGED 标记对应的出库单拣货失败
                                    if (
                                        in_array($task['ExceptionCode'], [
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_SHORT,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_DAMAGED
                                        ])
                                    ) {
                                        /** @var OutboundOrder $outboundOrder */
                                        $outboundOrder = $hybridPickingOrderJobTask->orderable;
                                        $outboundOrder->pick_failed_at = Carbon::now();
                                        $outboundOrder->save();
                                    }

                                    // SHORT & DAMAGED & TOTEFULL 以外的异常推送飞书
                                    if (
                                        !in_array($task['ExceptionCode'], [
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_SHORT,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_DAMAGED,
                                            HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL,
                                        ])
                                    ) {
                                        Feishu::sendNotifyText(
                                            '混合拣货回调异常：'
                                            . \PHP_EOL . '拣选数量' . $task['ExecQty'] . '与任务数量' . $hybridPickingOrderJobTask->task_qty . '不一致。'
                                            . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                            Feishu::LEVEL_ERROR,
                                            [Feishu::TAG_HYBRID_PICKING]
                                        );
                                    }
                                }
                            // 无异常
                            } else {
                                // 检查 task 数量是否拣够
                                if ($hybridPickingOrderJobTask->task_qty == $hybridPickingOrderJobTask->exec_qty) {
                                    // SINGLE 类型直接完成拣货
                                    if($hybridPickingOrderJobTask->job->single_unit){
                                        $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_SORTED;
                                    }else{
                                        $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_PICKCOMPLETED;
                                    }
                                } else {
                                    Feishu::sendNotifyText(
                                        '混合拣货回调异常：'
                                        . \PHP_EOL . 'PICKCOMPLETE 拣选数量' . $task['ExecQty'] . '与累计拣选数量' . $hybridPickingOrderJobTask->exec_qty . '不一致。'
                                        . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                        Feishu::LEVEL_ERROR,
                                        [Feishu::TAG_HYBRID_PICKING]
                                    );
                                }
                            }
                            $hybridPickingOrderJobTask->save();
                        }
                    }

                    /** @var OutboundOrder $outboundOrder */
                    $outboundOrder = $orderJob->tasks[0]->orderable;

                    // 全部完成
                    // 作业下属子任务是否全部完成
                    if (
                        0 == $orderJob->tasks()
                            ->whereNotIn('state', [HybridPickingOrderJobTask::STATE_SORTED, HybridPickingOrderJobTask::STATE_PICKCOMPLETED])
                            ->count()
                    ) {
                        // 「SINGLE」作业直接标记为「等待出库」
                        if (HybridPickingOrderJob::JOB_METHOD_SINGLE == $orderJob->job_method) {
                            $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND;
                            // 订单完成拣货
                            self::processOutboundOrder($outboundOrder, 'finish_sort', $requestData);
                        } elseif (HybridPickingOrderJob::JOB_METHOD_STANDARD == $orderJob->job_method) {
                            // 标准作业「STANDARD」,标记为「等待二次分拣」
                            $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_RESORT;
                        }

                        // 子任务已全部完成，还有异常，说明回调顺序错乱
                        if ($exceptionCount > 0) {
                            Feishu::sendNotifyText(
                                '混合拣货回调异常：'
                                . \PHP_EOL . 'PICKCOMPLETE 回调顺序错乱，请检查'
                                . \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
                                Feishu::LEVEL_WARN,
                                [Feishu::TAG_HYBRID_PICKING]
                            );
                        }
                    // 有未完成 task
                    } else {
                        // 没有「totefull」处理中的任务，肯定有失败的任务
                        if (!$hasToteFullException && $orderJob->tasks()
                        ->where('state', HybridPickingOrderJobTask::STATE_FAILED)
                        ->count() > 0 ) {
                            // 「SINGLE」作业有失败任务时-标记作业失败
                            if (HybridPickingOrderJob::JOB_METHOD_SINGLE == $orderJob->job_method) {
                                // 有失败的任务，标记作业失败
                                $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL;
                                $orderJob->save();
                            } elseif (HybridPickingOrderJob::JOB_METHOD_STANDARD == $orderJob->job_method) {
                                // 标准作业「STANDARD」
                                // 1. 有进行中 任务时-不标记作业失败
                                // 2. 没有进行中 任务时-标记作业失败，不进入二次分拣
                                if (0 == $orderJob->tasks()
                                    ->whereIn('state', [HybridPickingOrderJobTask::STATE_PROCESSING])
                                    ->count()
                                ) {
                                    // 没有进行中、PICKCOMPLETED 任务时-标记作业失败
                                    $orderJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL;
                                    $orderJob->save();
                                }
                            }

                            // 不管什么类型的作业
                            // 作业下属子任务全部失败且 picks exec_qty 总和 = 0，则标记作业取消，并将作业订单退回到等待分拣状态
                            if (
                                0 == $orderJob->tasks()
                                    ->where('state', '<>', HybridPickingOrderJobTask::STATE_FAILED)
                                    ->count()
                                && 0 == $orderJob->picks()->sum('exec_qty')
                            ) {
                                // 标记因为取消，订单退回到等待分拣状态
                                $orderJob->state = HybridPickingOrderJob::STATE_CANCELED;
                                self::processOutboundOrder($outboundOrder, 'cancel_sort', $requestData);
                            }
                        }
                    }
                    $orderJob->save();

                    // 作业结束释放料箱-料格
                    $orderJob->releaseToteBin();
                });

                // 检查作业所属批次的拣货作业是否全部完成
                /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($orderJob->batch_id);
                $batchOutboundOrder->checkIsHybridCompleted();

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
     * 释放分拣墙
     * @return void
     */
    public function releaseWallCell()
    {
        HybridPickingWallCell::where('current_job_id', $this->id)->first()?->release();
    }
    /**
     * 检查作业所属批次的拣货任务是否全部符合状态，并切换作业自身状态
     */
    private function checkTaskStateAndSave($subState, $selfState)
    {
        if (0 == $this->tasks()->where('state', '<>', $subState)->count()) {
            $this->state = $selfState;
            $this->save();
            if($this->state == self::STATE_SCANNED){
                // 记录已扫描事件日志
                $this->scannedEvent();
            }
            if($this->state == self::STATE_OUTBOUND){
                // 记录已出库事件日志
                $this->outboundEvent();
                $this->releaseWallCell();
            }
        }
    }
    /**
     * 检查作业所属批次的拣货任务是否全部扫描完成
     */
    public function checkTaskScaned()
    {
        $this->checkTaskStateAndSave(HybridPickingOrderJobTask::STATE_SCANNED, self::STATE_SCANNED);
    }
    /**
     * 检查作业所属批次的拣货任务是否全部出库完成
     */
    public function checkTaskOutbounded()
    {
        $this->checkTaskStateAndSave(HybridPickingOrderJobTask::STATE_OUTBOUND, self::STATE_OUTBOUND);
    }
    /**
     * 检查作业所属批次的拣货任务是否全部完成
     */
    public function checkTaskCompleted()
    {
        $this->checkTaskStateAndSave(HybridPickingOrderJobTask::STATE_COMPLETED, self::STATE_COMPLETED);
    }

    /**
     * pickcomplete 以后订单后续处理逻辑
     * @param OutboundOrder $outboundOrder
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
    public static function processOutboundOrder(OutboundOrder $outboundOrder, string $event, $requestData)
    {
        // 如果订单已删除则发送飞书通知 warn
        if (null != $outboundOrder->deleted_at) {
            Feishu::sendNotifyText(
                '混合拣货回调异常：'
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
     * @param HybridPickingOrderJobEventLog $hybridPickingOrderJobEventLog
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
    public static function handleErrorMsg(string $errorMsg, array $requestData, string $exceptionCode, HybridPickingOrderJobEventLog $hybridPickingOrderJobEventLog, bool $throw = false)
    {
        // 更新 HybridPickingOrderJobEventLog
        $hybridPickingOrderJobEventLog->is_exception = true;
        $hybridPickingOrderJobEventLog->exception_code = $exceptionCode;
        $hybridPickingOrderJobEventLog->exception_reason = $errorMsg;
        $hybridPickingOrderJobEventLog->event_result .= '-异常';
        $hybridPickingOrderJobEventLog->save();

        $errorMsg .= \PHP_EOL . \json_encode($requestData, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);

        // 抛出错误
        if ($throw) {
            throw new Exception($errorMsg);
        } else {
            // 直接推送飞书
            Feishu::sendNotifyText($errorMsg, Feishu::LEVEL_ERROR, [
                Feishu::TAG_HYBRID_PICKING,
            ]);
        }
    }
    // @codingStandardsIgnoreEnd
}
