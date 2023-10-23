<?php

namespace App\Models;

use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotPutawayJobs extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    public const STATE_CREATED = 'CREATED';
    public const STATE_PROCESSING = 'PROCESSING';
    public const STATE_COMPLETED = 'COMPLETED';
    public const STATE_FAILED = 'FAILED';
    public const STATE_CANCELED = 'CANCELED';

    protected $fillable = [
        'warehouse_id',
        'admin_id',
        'robot_id',
        'tote_id',
        'event_type',
        'license_plate',
        'job_date'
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

    public function tasks()
    {
        return $this->hasMany(RobotPutawayJobTasks::class, 'job_id');
    }
}
