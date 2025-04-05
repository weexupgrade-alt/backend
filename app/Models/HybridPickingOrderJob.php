<?php

namespace App\Models;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HybridPickingTrait;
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
 */
class HybridPickingOrderJob extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;
    use HybridPickingTrait;

    public const STATE_CREATED = 'CREATED'; // 已创建
    public const STATE_PROCESSING = 'PROCESSING'; // 处理中
    public const STATE_CANCELED = 'CANCELED'; // 已取消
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

    public static $callbackEventsMap = [
        'TOTEINDUCT'            => '放置料箱',
        'PICK'                  => '拣选',
        'PICKCOMPLETE'          => '拣选完成',
        'TOTEMOVE'              => '料箱移动',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_PROCESSING,
            self::STATE_SORTED,
            self::STATE_SCANNED,
            self::STATE_OUTBOUND,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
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
            ->first();

        return $hybridPickingOrderJobEventLog->event_result ?? '';
    }

    /**
     * 获取最后的事件
     * @return mixed
     * @throws InvalidArgumentException
     */
    public function getLastCallbackEventAttribute()
    {
        $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::query()
            ->where('jobable_type', HybridPickingOrderJob::class)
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

        return $hybridPickingOrderJobEventLog->event_result ?? '';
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
                [HybridPickingOrderJob::STATE_PROCESSING]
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
            'JobId' => $this->id,
            'JobDate' => $this->created_at->format('Y-m-d\TH:i:s'),
            'JobPriority' => $this->job_priority,
            'JobPriorityGroup' => $this->job_priority_group,
            'RequestId' => self::createRequestId(),
            'SingleUnit' => $this->single_unit ? 'true' : 'false',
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
            'RequestId' => self::createRequestId(),
        ];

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
                    $orderJob->state = HybridPickingOrderJob::STATE_PROCESSING;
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
                Feishu::TAG_ROBOT,
            ]);
        }
    }
}
