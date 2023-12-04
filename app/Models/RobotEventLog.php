<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class RobotEventLog extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $casts = [
        'meta' => 'json',
    ];

    protected $fillable = [
        'jobable_id',
        'jobable_type',
        'event_name',
        'event_info',
        'request_id',
        'originator',
        'meta',
        'event_result',
    ];

    /**
     * 获取 job 对象
     * @return MorphTo
     */
    public function jobable()
    {
        return $this->morphTo();
    }

    public function getJobableTypeAttribute($value)
    {
        if (RobotOrderJob::class == $value) {
            return 'orderJob';
        } elseif (RobotPutawayJob::class == $value) {
            return 'putawayJob';
        } else {
            return $value;
        }
    }
}
