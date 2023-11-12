<?php

namespace App\Models;

use App\AdminUser;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\Traits\StateMachine;
use App\WarehouseEntriesStocktake;
use Illuminate\Support\Facades\DB;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Robot\RobotPutawayService;
use OwenIt\Auditing\Auditable as AuditableTrait;
use App\Services\Inventory\StorageManager\StorageManager;

class RobotPutawayJob extends Model implements Auditable
{
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_CONFIRMED = 'CONFIRMED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_REJECTED = 'REJECTED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'tote_id',
        'stocktake_id',
        'license_plate',
        'job_date'
    ];
    protected static function booted()
    {
        static::creating(
            function ($model) {
                if (empty($model->license_plate)) {
                    $tote = RobotTote::find($model->tote_id);
                    if (!$tote) {
                        throw new LogicException("没有找到料箱");
                    }
                    $model->license_plate = $tote->tote_sn;
                }
            }
        );
    }

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_CONFIRMED,
            self::STATE_PROCESSING,
            self::STATE_COMPLETED,
            self::STATE_REJECTED,
            self::STATE_FAILED,
            self::STATE_CANCELED
        ];
    }

    private function triggerEvent($eventName)
    {
        $this->checkEventAvailable($eventName);
        DB::transaction(function () use ($eventName) {
            $this->tasks->each(function ($task) use ($eventName) {
                $task->runEvent($eventName);
            });
            $this->runEvent($eventName);
        });
    }
    /**
     * Locus 确认执行上架任务
     */
    public static function jobUpdated($jobId, $eventName)
    {
        $job = self::find($jobId);
        if ($job) {
            $job->triggerEvent($eventName);
        }
    }
    public static function jobMoved($jobId, $robotSn)
    {
        $job = self::find($jobId);
        if ($job) {
            $robot = Robot::where('robot_sn', $robotSn)->first();
            $job->robot_id = $robot->id;
            $job->job_robot = $robotSn;
            $job->save();
        }
    }
    public static function jobRejected($jobId, $reason, $triggerEvent = false)
    {
        $job = self::find($jobId);
        if ($job) {
            $job->event_info = $reason;
            $job->save();
            if ($triggerEvent) {
                $job->triggerEvent('reject');
            }
        }
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = self::getStateLists();
        $events = [
            [
                'name' => 'confirm' ,
                'from' => self::STATE_CREATED,
                'to' => self::STATE_CONFIRMED,
            ],
            [
                'name' => 'process',
                'from' => self::STATE_CONFIRMED,
                'to' => self::STATE_PROCESSING,
            ],
            [
                'name' => 'complete',
                'from' => self::STATE_PROCESSING,
                'to' => self::STATE_COMPLETED,
            ],
            [
                'name' => 'reject',
                'from' => self::STATE_CREATED,
                'to' => self::STATE_REJECTED,
            ],
            [
                'name' => 'fail',
                'from' => [self::STATE_PROCESSING,self::STATE_CONFIRMED,self::STATE_CREATED],
                'to' => self::STATE_FAILED,
            ],
            [
                'name' => 'cancel' ,
                'from' => [self::STATE_PROCESSING,self::STATE_CONFIRMED,self::STATE_CREATED],
                'to' => self::STATE_CANCELED,
            ],
        ];
        $this->createMachine($states, self::STATE_CREATED, $events);
    }

    public function checkEventAvailable($eventName)
    {
        $available = array_column($this->events, 'name');
        if (!in_array($eventName, $available)) {
            throw new LogicException('事件不存在');
        }
    }

    /**
     * 请求 Locus 执行上架任务
     */
    public function confirmJob()
    {
        $service = new RobotPutawayService();
        $service->new($this);
    }

    public function cancelJob()
    {
        $service = new RobotPutawayService();
        $service->cancel($this);
    }

    public function rejectJob(string $reason)
    {
        $service = new RobotPutawayService();
        $service->reject($this, $reason);
    }
    /**
     * 完成上架任务,修改库存等数据
     */
    public function completeJob()
    {
        DB::transaction(function () {
            $this->jobDoPutAway();
            $this->runEvent('complete');
        });
    }

    public function jobDoPutAway()
    {
        $tasks = $this->tasks();
        $entry = $tasks->first()->order;
        if (!$entry instanceof WarehouseEntry) {
            throw new LogicException('订单不存在');
        }
        $shelvesData = [];
        $storageNumberList = [];
        $tasks->each(function ($task) use (&$shelvesData, &$storageNumberList) {
            // 仅操作完成的 Task
            if ($task->currentState() == RobotPutawayJobTask::STATE_COMPLETED) {
                $shelvesData[] = [
                    'commodity_id' => $task->commodity_id,
                    'SKU' => $task->item_no,
                    'storage_area' => $task->storage_area,
                    'container_id' => $task->container_id,
                    'count' => $task->exec_qty,
                    'maxcount' => $task->warehouseStorage()->maxcount,
                ];
                $storageNumberList[] = $task->container_id;
            }
        });
        if (empty($shelvesData)) {
            throw new LogicException('没有需要上架的数据');
        }

        // 此处机器人验证上架数据和储位3.0验证不同，机器人只验证清点数量与上架数量是否一致
        if (!$this->stocktake || $this->stocktake->items->count() == 0) {
            throw new LogicException('清点数据不存在');
        }
        $this->stocktake->items->each(function ($item) use ($shelvesData) {
            $commodityShelvesCount = collect($shelvesData)->filter(function ($row) use ($item) {
                    return $row['commodity_id'] == $item->commodity_id;
            })->sum('count');
            if ($commodityShelvesCount != intval($item->count)) {
                $commodity = $item->commodity;
                throw new LogicException('商品：' . $commodity->barCode . '；清点数量：' . $item->count . '；上架数量：' . $commodityShelvesCount . '；不一致');
            }
        });

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        list($status, $msg) = $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);
        if ($status) {
            throw new LogicException($msg);
        }
        try {
            // 没有其他人执行，那么就开始锁定
            $storageManager->batchStorageLock($storageNumberList, $entry->warehouse_id);

            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
            $entry->runCharge([$shelvesData, $this->stocktake_id]);

            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
            // 解除料箱占用
            $this->tote->releaseOccupy();
        } catch (\Exception $exception) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
            throw new LogicException($exception->getMessage());
        }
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
        return $this->hasOne(WarehouseEntriesStocktake::class, 'id', 'stocktake_id');
    }
}
