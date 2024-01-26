<?php

namespace App\Models;

use App\Services\Notify\Feishu;
use App\WarehousesStorage;
use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use App\Services\Notify\NotifyServer;
use App\WarehouseEntriesStocktakeItem;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Robot\RobotPutawayService;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotPutawayJobTask extends Model implements Auditable
{
    use SoftDeletes;
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_ACCEPT = 'ACCEPT';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';
    public const STATE_REJECT = 'REJECT';

    public const TASK_STATUS_COMPLETED = 'COMPLETED';
    public const TASK_STATUS_CANCELLED = 'CANCELLED';

    public const TASK_TYPE_PUT = 'PUT';
    public const TASK_TYPE_PUTDROP = 'PUTDROP';

    public const EXCEPTION_CODE_SHORT = 'SHORT';
    public const EXCEPTION_CODE_PROBLEM = 'PROBLEM';

    protected $fillable = [
        'job_id',
        'warehouse_id',
        'container_id',
        'storage_area',
        'user_id',
        'bin_id',
        'commodity_id',
        'inner_license_plate',
        'orderable_id',
        'order_sn',
        'orderable_type',
        'cust_owner',
        'site_id',
        'task_qty',
        'task_type',
        'task_location',
        'item_no',
        'item_upc',
        'item_length',
        'item_width',
        'item_height',
        'item_weight',
        'item_image_url',
        'custom_1',
        'custom_2',
        'custom_3',
        'custom_4',
        'custom_5',
        'custom_6',
        'custom_7',
        'custom_8',
        'custom_9',
        'custom_10',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_ACCEPT,
            self::STATE_PROCESSING,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_REJECT,
            self::STATE_CANCELED
        ];
    }

    public static function getTaskTypes()
    {
        return [
            self::TASK_TYPE_PUT,
            self::TASK_TYPE_PUTDROP,
        ];
    }

    /**
     * Locus 完成执行上架
     */
    public static function taskPutted($taskData)
    {
        $task = self::find($taskData['JobTaskId']);
        if ($task) {
            $task->task_type = $taskData['TaskType'];
            $task->exec_qty = $taskData['ExecQty'];
            $task->exec_user = $taskData['ExecUser'];
            $task->exec_date = $taskData['ExecDate'];
            $task->exec_robot = $taskData['ExecRobot'];
            // 子任务异常信息
            if (isset($taskData['ExceptionCode']) || isset($taskData['ExceptionReason'])) {
                $task->exception_code = $taskData['ExceptionCode'] ?? '';
                $task->exception_reason = $taskData['ExceptionReason'] ?? '';
            }
            if ($task->task_qty != $taskData['ExecQty']) {
                NotifyServer::sendInfo("RobotPutaway任务上架数量与实际上架数量不符,任务ID:{$task->id},订单号:{$task->order_sn},计划上架数量:{$task->task_qty},实际上架数量:{$taskData['ExecQty']}", [
                    Feishu::TAG_ROBOT,
                ], Feishu::LEVEL_WARN);
            }
            $task->setStockTakePutItemCount($taskData['ExecQty']);
            // 实际执行数量为0，子任务失败
            if ($taskData['ExecQty'] < 1) {
                $task->runEvent('fail');
            } else {
                $task->runEvent('complete');
            }
        }
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = self::getStateLists();
        $events = [
            [
                'name' => 'accept' ,
                'from' => self::STATE_CREATED,
                'to' => self::STATE_ACCEPT,
            ],
            [
                'name' => 'process',
                'from' => self::STATE_ACCEPT,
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
                'to' => self::STATE_REJECT,
            ],
            [
                'name' => 'fail',
                'from' => [self::STATE_PROCESSING,self::STATE_ACCEPT,self::STATE_CREATED],
                'to' => self::STATE_FAILED,
            ],
            [
                'name' => 'cancel' ,
                'from' => [self::STATE_PROCESSING,self::STATE_ACCEPT,self::STATE_CREATED],
                'to' => self::STATE_CANCELED,
            ],
        ];
        $this->createMachine($states, self::STATE_CREATED, $events);
    }

    public function updateTask()
    {
        $service = new RobotPutawayService();
        return $service->updateEvent($this);
    }

    public function setStockTakePutItemCount($putItemCount)
    {
        $stocktakeItem = WarehouseEntriesStocktakeItem::where('stocktake_id', $this->job->stocktake->id)
                            ->where('commodity_id', $this->commodity_id)
                            ->where('warehouse_id', $this->warehouse_id)
                            ->first();
        if ($stocktakeItem) {
            $stocktakeItem->put_item_count = $putItemCount;
            $stocktakeItem->save();
        } else {
            NotifyServer::sendError(
                "RobotPutawayTask任务未找到清点商品，任务ID:{$this->id},订单号:{$this->order_sn},商品ID:{$this->commodity_id},仓库ID:{$this->warehouse_id},计划上架数量:{$this->task_qty},实际上架数量:{$putItemCount}",
                [Feishu::TAG_ROBOT],
                Feishu::LEVEL_ERROR
            );
        }
    }

    public function job()
    {
        return $this->belongsTo(RobotPutawayJob::class, 'job_id');
    }
    public function order()
    {
        return $this->morphTo('orderable');
    }
    public function warehouseStorage()
    {
        return WarehousesStorage::where('container_id', $this->container_id)
        ->where('storage_area', $this->storage_area)
        ->where('warehouse_id', $this->warehouse_id)
        ->first();
    }
}
