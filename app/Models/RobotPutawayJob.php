<?php

namespace App\Models;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\External\Robot\RobotPutawayService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\RobotPutawayJob
 *
 * @property int $id
 * @property int $warehouse_id 所属仓库编号
 * @property int $admin_id 操作人ID
 * @property int|null $robot_id 执行机器人ID
 * @property int $tote_id 料箱ID
 * @property int $stocktake_id 清点记录ID
 * @property string $source_type 任务来源类型
 * @property string $state 任务状态
 * @property string|null $event_info 关于事件的额外信息
 * @property string $license_plate 许可证板
 * @property string|null $error_message 系统内部错误信息
 * @property string $job_date 请求时间
 * @property int $job_priority 优先级
 * @property string|null $job_station 交付位置的站点
 * @property string|null $job_robot 机器人标识符
 * @property string|null $order_sn 头程或出库订单号
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read AdminUser|null $adminUser
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read array $actions
 * @property-read mixed $item_barcode
 * @property-read mixed $item_sku
 * @property-read mixed $last_callback_event
 * @property-read mixed $last_request_event
 * @property-read \App\Models\Robot|null $robot
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read InboundOrderStocktake|null $stocktake
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\RobotPutawayJobTask[] $tasks
 * @property-read int|null $tasks_count
 * @property-read \App\Models\RobotTote|null $tote
 */
class RobotPutawayJob extends Model implements Auditable
{
    use SoftDeletes;
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    private $taskOrder;

    public const STATE_CREATED = 'CREATED'; // 已创建
    public const STATE_REJECT = 'REJECT'; // 已拒绝
    public const STATE_ACCEPT = 'ACCEPT'; // 已接受
    public const STATE_PROCESSING = 'PROCESSING'; // 处理中
    public const STATE_CANCELING_FROM_ACCEPT = 'CANCELING_FROM_ACCEPT'; // 从 ACCEPT 状态取消中
    public const STATE_CANCELING_FROM_PROCESSING = 'CANCELING_FROM_PROCESSING'; // 从 PROCESSING 取消中
    public const STATE_CANCELED = 'CANCELED'; // 已取消
    public const STATE_UPDATING = 'UPDATING'; // 更新中
    public const STATE_COMPLETED = 'COMPLETED'; // 已完成
    public const STATE_FAILED = 'FAILED'; // 失败
    public const STATE_SYSTEM_PUTAWAY_FAILED = 'SYSTEM_PUTAWAY_FAILED'; // 上架失败

    public const SOURCE_TYPE_WAREHOUSE_ENTRY = 'WAREHOUSE_ENTRY'; // 头程上架
    public const SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT = 'BULK_ENTRIES_NON_TRANSPORT'; // 大宗非转运上架
    public const SOURCE_TYPE_TRANSFER = 'TRANSFER'; // 补货上架

    // @codingStandardsIgnoreStart
    public static $callbackEventsMap = [
        'ACCEPT'         => '作业已接受',
        'REJECT'         => '作业被拒绝',
        'CANCELCOMPLETE' => '作业取消完成',
        'CANCELREJECT'   => '作业取消被拒绝',
        'UPDATECOMPLETE' => '作业更新完成',
        'UPDATEREJECT'   => '作业更新被拒绝',
        'PUTINDUCT'      => '作业开始',
        'PUTMOVE'        => '迁移机器人',
        'PUT'            => '上架',
        'PUTCOMPLETE'    => '作业完成',
    ];
    // @codingStandardsIgnoreEnd

    protected $appends = [
        'item_sku',
        'item_barcode',
        'last_request_event',
        'last_callback_event',
        'actions',
    ];

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'tote_id',
        'stocktake_id',
        'source_type',
        'license_plate',
        'job_date',
        'order_sn',
    ];
    protected static function booted()
    {
        static::creating(
            function ($model) {
                $warehouse = Warehouse::find($model->warehouse_id);
                if (!$warehouse->has_robot_service) {
                    throw new LogicException(Helper::trans('robot-putaway-job.booted.warehouse-not-support-robot'));
                }
                if (empty($model->license_plate)) {
                    $tote = RobotTote::find($model->tote_id);
                    if (!$tote) {
                        throw new LogicException(Helper::trans('robot-putaway-job.booted.tote-not-found'));
                    }
                    $model->license_plate = $tote->tote_sn;
                }
            }
        );
    }
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = self::getStateLists();
        $events = [
            [
                'name' => 'accept' ,
                'from' => [self::STATE_CREATED,self::STATE_CANCELING_FROM_ACCEPT],
                'to' => self::STATE_ACCEPT,
            ],
            [
                'name' => 'process',
                'from' => [self::STATE_ACCEPT,self::STATE_CANCELING_FROM_PROCESSING],
                'to' => self::STATE_PROCESSING,
                'after' => function () {
                    $this->afterProcessJob();
                }
            ],
            [
                'name' => 'complete',
                'from' => [self::STATE_PROCESSING,self::STATE_SYSTEM_PUTAWAY_FAILED,self::STATE_FAILED],
                'to' => self::STATE_COMPLETED,
            ],
            [
                'name' => 'reject',
                'from' => [self::STATE_CANCELING_FROM_ACCEPT,self::STATE_CANCELING_FROM_PROCESSING,self::STATE_UPDATING,self::STATE_CREATED],
                'to' => self::STATE_REJECT,
                'after' => function () {
                    $this->afterRejectJob();
                }
            ],
            [
                'name' => 'fail',
                'from' => [self::STATE_PROCESSING,self::STATE_ACCEPT,self::STATE_CREATED],
                'to' => self::STATE_FAILED,
            ],
            [
                'name' => 'cancel_from_accept',
                'from' => self::STATE_ACCEPT,
                'to' => self::STATE_CANCELING_FROM_ACCEPT,
            ],
            [
                'name' => 'cancel_from_processing',
                'from' => self::STATE_PROCESSING,
                'to' => self::STATE_CANCELING_FROM_PROCESSING,
            ],
            [
                'name' => 'cancel',
                'from' => [self::STATE_CANCELING_FROM_PROCESSING,self::STATE_CANCELING_FROM_ACCEPT],
                'to' => self::STATE_CANCELED,
                'after' => function () {
                    $this->afterCancelJob();
                }
            ],
            [
                'name' => 'unfinish',
                'from' => self::STATE_PROCESSING,
                'to' => self::STATE_SYSTEM_PUTAWAY_FAILED,
            ],
        ];
        $this->createMachine($states, self::STATE_CREATED, $events);
    }
    private function triggerEvent($eventName)
    {
        DB::transaction(function () use ($eventName) {
            $this->tasks->each(function ($task) use ($eventName) {
                if ($task->canRunEvent($eventName)) {
                    $task->runEvent($eventName);
                }
            });
            $this->runEvent($eventName);
        });
    }
    private function setRobot($robotSn)
    {
        $robot = Robot::where('robot_sn', $robotSn)->first();
        if ($robot) {
            $this->robot_id = $robot->id;
        }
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

        return $this->getAdminActions();
    }

    /**
     * 获取作业的 admin actions
     * @return array
     */
    protected function getAdminActions(): array
    {
        $actions = ['view-tasks', 'view-logs'];

        if ($this->state == static::STATE_SYSTEM_PUTAWAY_FAILED) {
            $actions = array_merge($actions, ['resend']);
        }

        if ($this->state == static::STATE_ACCEPT || $this->state == static::STATE_PROCESSING) {
            $actions = array_merge($actions, ['cancel']);
        }

        return $actions;
    }

    public static function getSourceLists()
    {
        return [
            self::SOURCE_TYPE_TRANSFER,
            self::SOURCE_TYPE_WAREHOUSE_ENTRY,
            self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
        ];
    }
    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
            self::STATE_CANCELING_FROM_ACCEPT,
            self::STATE_CANCELING_FROM_PROCESSING,
            self::STATE_CANCELED,
            self::STATE_UPDATING,
            self::STATE_COMPLETED,
            self::STATE_REJECT,
            self::STATE_FAILED,
            self::STATE_SYSTEM_PUTAWAY_FAILED,
        ];
    }
    /**
     * Locus 回调后执行的操作
     */
    public function jobCallBackHandle($data)
    {
        switch ($data['EventType']) {
            case 'ACCEPT':
            case 'UPDATECOMPLETE':
                $this->jobUpdated('accept');
                break;
            case 'CANCELCOMPLETE':
                $this->jobUpdated('cancel');
                break;
            case 'PUTINDUCT':
                $this->jobStarted($data['JobStation'] ?? '', $data['JobRobot']);
                break;
            case 'UPDATEREJECT':
                $triggerEvent = false;
                $this->jobRejected($data['EventInfo'], $triggerEvent);
                break;
            case 'CANCELREJECT':
                $this->jobCancelRejected($data['EventInfo']);
                break;
            case 'REJECT':
                $triggerEvent = true;
                $this->jobRejected($data['EventInfo'], $triggerEvent);
                break;
            case 'PUTMOVE':
                $this->jobMoved($data['JobRobot']);
                break;
            case 'PUT':
                $tasks = $data['JobTasks']['PutawayJobResultTask'];
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }
                foreach ($tasks as $task) {
                    RobotPutawayJobTask::taskPutted($task);
                }
                break;
            case 'PUTCOMPLETE':
                $this->completeJob();
                break;
        }
    }
    public function jobUpdated($eventName)
    {
        $this->triggerEvent($eventName);
    }
    public function jobStarted($station, $robotSn)
    {
        $this->setRobot($robotSn);
        $this->job_station = $station;
        $this->job_robot = $robotSn;
        $this->save();
        $this->triggerEvent('process');
    }
    public function jobMoved($robotSn)
    {
        $this->setRobot($robotSn);
        $this->job_robot = $robotSn;
        $this->save();
    }
    public function jobRejected($reason, $triggerEvent = false)
    {
        $this->event_info = $reason;
        $this->save();
        if ($triggerEvent) {
            $this->triggerEvent('reject');
        }
    }
    public function afterRejectJob()
    {
        $order = $this->getTaskOrder();
        if ($order instanceof WarehouseStorageRobotTask) {
            $order->runEvent('reject');
        }
        // 拒绝关联的清点任务
        if ($this->stocktake->canRunEvent('reject')) {
            $this->stocktake->runEvent('reject');
        }
        // 解除料箱占用
        $this->tote->releaseOccupy();
    }
    public function jobCancelRejected($reason)
    {
        $this->event_info = $reason;
        if ($this->isState(self::STATE_CANCELING_FROM_ACCEPT)) {
            $this->runEvent('accept');
        }
        if ($this->isState(self::STATE_CANCELING_FROM_PROCESSING)) {
            $this->runEvent('process');
        }
    }
    /**
     * 请求 Locus 执行上架任务
     */
    public function confirmJob()
    {
        if (!$this->isState(self::STATE_CREATED)) {
            throw new LogicException(Helper::trans('robot-putaway-job.confirm-job.invalid-state'));
        }
        $service = new RobotPutawayService();
        return $service->newEvent($this);
    }
    /**
     * 移除对应储位的锁
     */
    public function releaseStorageLock()
    {
//        $storageNumberList = $this->tasks()->pluck('storage_area', 'container_id')->unique()->toArray();
        $storageNumberList = $this->tasks
            ->map(fn($item) => [$item['container_id'] => $item['storage_area']])
            ->toArray();
        $storageManager = new StorageManager();
        $storageManager->batchStorageDeleteLock($storageNumberList, $this->warehouse_id, StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY);
        /**
         * 储位在没有产品的时候会释放，释放前会检查排他锁
         * 此处释放了储位的排他锁，需要主动检查一下储位上的产品数量是否为 0
         * 若为 0 ，则释放储位
         * */
        foreach ($storageNumberList as $lockData) {
            foreach ($lockData as $containerId => $storageArea) {
                $storage = WarehouseStorage::where('container_id', $containerId)
                    ->where('storage_area', $storageArea)
                    ->where('warehouse_id', $this->warehouse_id)
                    ->first();
                if ($storage) {
                    $storage->tryRelease();
                }
            }
        }
    }
    public function tryCancelJob()
    {
        if (
            !in_array($this->currentState(), [
                self::STATE_ACCEPT,
                self::STATE_PROCESSING
            ])
        ) {
            throw new LogicException(Helper::trans('robot-putaway-job.try-cancel-job.invalid-state'));
        }
        if ($this->isState(self::STATE_ACCEPT)) {
            $this->runEvent('cancel_from_accept');
        }
        if ($this->isState(self::STATE_PROCESSING)) {
            $this->tasks()->each(function ($task) {
                if ($task->isState(RobotPutawayJobTask::STATE_COMPLETED)) {
                    throw new LogicException(Helper::trans('robot-putaway-job.try-cancel-job.has-completed-subtasks'));
                }
            });
            $this->runEvent('cancel_from_processing');
        }
    }
    public function cancelJob()
    {
        $this->tryCancelJob();
        $service = new RobotPutawayService();
        return $service->cancelEvent($this);
    }
    public function afterCancelJob()
    {
        $order = $this->getTaskOrder();
        if ($order instanceof WarehouseStorageRobotTask) {
            $order->runEvent('cancel');
        }
        // 取消关联的清点任务
        if ($this->stocktake->canRunEvent('cancel')) {
            $this->stocktake->runEvent('cancel');
        }
        // 解除储位排他锁
        $this->releaseStorageLock();
        // 解除料箱占用
        $this->tote->releaseOccupy();
    }
    public function afterProcessJob()
    {
        $order = $this->getTaskOrder();
        if ($order instanceof WarehouseStorageRobotTask) {
            $order->tryOnShelf();
        }
    }
    public function rejectJob(string $reason)
    {
        $service = new RobotPutawayService();
        return $service->rejectEvent($this, $reason);
    }
    /**
     * 完成上架任务,修改库存等数据
     */
    public function completeJob()
    {
        // 前置检查
        if (!$this->stocktake || $this->stocktake->items->count() == 0) {
            throw new LogicException(Helper::trans('robot-putaway-job.complete-job.stocktake-not-exist'));
        }

        // 不管后续逻辑是否成功，先解除料箱占用
        $this->tote->releaseOccupy();

        DB::transaction(function () {
            // 完成清点
            $this->stocktake->runEvent('finished');

            if (
                $this->source_type == self::SOURCE_TYPE_WAREHOUSE_ENTRY ||
                $this->source_type == self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
            ) {
                $this->warehouseEntryDoPutaway();
            }
            if ($this->source_type == self::SOURCE_TYPE_TRANSFER) {
                if (!$this->getTaskOrder() instanceof WarehouseStorageRobotTask) {
                    throw new LogicException(Helper::trans('robot-putaway-job.complete-job.replenishment-task-not-exist'));
                }
                // 单次清点任务可能无法补满库存,在补货任务中尝试完成
                $this->getTaskOrder()->tryFinish();
            }
            $this->runEvent('complete');
        });
    }

    public function warehouseEntryDoPutaway()
    {
        $entry = $this->getTaskOrder();
        if (
            (!$entry instanceof InboundOrder && $this->source_type == self::SOURCE_TYPE_WAREHOUSE_ENTRY) ||
            (!$entry instanceof InboundOrder && $this->source_type == self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT)
        ) {
            throw new LogicException(Helper::trans('robot-putaway-job.warehouse-entry-do-putaway.inbound-order-not-exist'));
        }
        $tmpData = [];
        $this->tasks()->each(function ($task) use (&$tmpData) {
            // 仅操作完成的 Task
            if ($task->currentState() == RobotPutawayJobTask::STATE_COMPLETED) {
                $contanierId = $task->storage_area . $task->container_id;
                if (isset($tmpData[$contanierId])) {
                    // 不同 Task 但同一个储位，数量相加
                    $tmpData[$contanierId]['count'] += $task->exec_qty;
                } else {
                    $tmpData[$contanierId] = [
                        'commodity_id' => $task->commodity_id,
                        'SKU' => $task->item_no,
                        'storage_area' => $task->storage_area,
                        'container_id' => $task->container_id,
                        'count' => $task->exec_qty,
                        'maxcount' => $task->warehouseStorage()->maxcount,
                        'stocktake_item_id' => $task->stocktake_item_id,
                    ];
                }
            }
        });
        $shelvesData = array_values($tmpData);

        if (empty($shelvesData)) {
            throw new LogicException(Helper::trans('robot-putaway-job.warehouse-entry-do-putaway.no-shelves-data'));
        }

        // 此处机器人验证上架数据和储位3.0验证不同，机器人只验证上架数量大于 0
        $shelvesTotalCount = collect($shelvesData)->sum('count');
        if ($shelvesTotalCount < 1) {
            throw new LogicException(Helper::trans('robot-putaway-job.warehouse-entry-do-putaway.no-actual-goods'));
        }

        // 在这里进行一个判断，
        // 如果是快递类型的头程上架，那么上架数量，+ 已上架数量，
        // 是否超过了 箱子预处理的最大数量
//        if ($entry->entry_type == InboundOrder::TYPE_EXPRESS && !$entry->is_transport) {
//            $totalPutCount = $entry->item_real_count;
//            $needPutCount = collect($shelvesData)->sum('count');
//            // 预处理数量
//            $receivedCount = $entry->calGetReceivedCount();
//            if ($needPutCount + $totalPutCount > $receivedCount) {
//                throw new LogicException('本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量');
//            }
//        }

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
//        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->unique()->toArray();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        // 机器人上架之前，已经使用排他锁锁定了储位，此处检查的是短时并发锁
        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);
        try {
            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehouseStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
            $entry->runCharge([$shelvesData, $this->stocktake_id, false]);

            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id, StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY);
        } catch (\Exception $exception) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id, StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY);
            Helper::writeLog('robot_putaway_job_error', $exception->getTraceAsString());
            throw $exception;
        }
    }

    public function getTaskOrder()
    {
        if (!$this->taskOrder) {
            $this->taskOrder = $this->tasks()->first()->order;
        }
        return $this->taskOrder;
    }
    public function getItemSkuAttribute()
    {
        return $this->tasks()->first()->item_no ?? '';
    }
    public function getItemBarcodeAttribute()
    {
        return $this->tasks()->first()->item_upc ?? '';
    }
    public function getLastRequestEventAttribute()
    {
        $eventLog = RobotEventLog::where('jobable_id', $this->id)
            ->where('jobable_type', RobotPutawayJob::class)
            ->where('originator', 'ZIPTO')
            ->orderBy('created_at', 'desc')
            ->first();

        return $eventLog->event_result ?? '';
    }
    public function getLastCallbackEventAttribute()
    {
        $eventLog = RobotEventLog::where('jobable_id', $this->id)
            ->where('jobable_type', RobotPutawayJob::class)
            ->where(function (Builder $query) {
                $query->whereNull('request_id')
                    ->orWhere('request_id', '');
            })
            ->where('originator', 'LOCUS')
            ->orderBy('created_at', 'desc')
            ->first();
        return $eventLog->event_result ?? '';
    }
    public function tasks()
    {
        return $this->hasMany(RobotPutawayJobTask::class, 'job_id');
    }
    public function robot()
    {
        return $this->hasOne(Robot::class, 'id', 'robot_id');
    }
    public function tote()
    {
        return $this->hasOne(RobotTote::class, 'id', 'tote_id');
    }
    public function adminUser()
    {
        return $this->hasOne(AdminUser::class, 'id', 'admin_id');
    }
    public function stocktake()
    {
        return $this->hasOne(InboundOrderStocktake::class, 'id', 'stocktake_id');
    }
}
