<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

/**
 *
 * @package App\Models
 */
class RobotOrderJobPicking extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'job_id',
        'task_id',
        'eventlog_id',
        'tote_id',
        'tote_sn',
        'bin_id',
        'label_sn',
        'task_qty',
        'exec_qty',
        'exec_user',
        'exec_date',
        'exec_robot',
        'task_location',
        'execption_code',
        'execption_reason',
    ];

    public function job()
    {
        return $this->belongsTo(RobotOrderJob::class, 'job_id');
    }
}
