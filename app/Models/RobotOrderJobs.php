<?php

namespace App\Models;

use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotOrderJobs extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    public const JOB_METHOD_STANDARD = 'STANDARD';
    public const JOB_METHOD_SINGLE = 'SINGLE';

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'robot_id',
        'tote_id',
        'event_type',
        'job_date',
        'job_method'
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
    public static function getJobMethods()
    {
        return [
            self::JOB_METHOD_STANDARD,
            self::JOB_METHOD_SINGLE,
        ];
    }

    public function tasks()
    {
        return $this->hasMany(RobotOrderJobTasks::class, 'job_id');
    }
}
