<?php

namespace App\Models;

use App\WarehousesStorage;
use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Robot\RobotPutawayService;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotPutawayJobTask extends Model implements Auditable
{
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_CONFIRMED = 'CONFIRMED';
    public const STATE_REJECTED = 'REJECTED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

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
    ];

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
            $task->runEvent('complete');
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

    public function updateTask()
    {
        $service = new RobotPutawayService();
        $service->update($this);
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
        ->where('storage_area', $this->storage_area)->first();
    }
}
