<?php

namespace App\Models;

use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotOrderJobTasks extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    public const TASK_TYPE_PICK = 'PICK';
    public const TASK_TYPE_PACK = 'PACK';

    public const TASK_STATUS_COMPLETED = 'COMPLETED';
    public const TASK_STATUS_CANCELED = 'CANCELED';

    public const EXCEPTION_CODE_SHORT = 'SHORT';
    public const EXCEPTION_CODE_TOTEFULL = 'TOTEFULL';

    protected $fillable = [
        'job_id',
        'warehouse_id',
        'container_id',
        'sotrage_area',
        'user_id',
        'commodity_id',
        'orderable_id',
        'orderable_type',
        'event_action',
        'cust_owner',
        'task_type',
        'task_location',
        'item_no',
        'item_upc',
    ];

    public static function getStateLists()
    {
        return [
            self::STATE_CREATED,
            self::STATE_PROCESSING,
            self::STATE_COMPLETED,
            self::STATE_FAILED,
            self::STATE_CANCELED
        ];
    }

    public static function getTaskTypes()
    {
        return [
            self::TASK_TYPE_PICK,
            self::TASK_TYPE_PACK,
        ];
    }
}
