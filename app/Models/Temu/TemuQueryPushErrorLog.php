<?php

namespace App\Models\Temu;

use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryPushErrorLog
 *
 * @package App\Models\Temu
 * @property int $id
 * @property int $user_id
 * @property string $push_type
 * @property string $host
 * @property string $origin_host
 * @property array $append
 * @property array $request
 * @property array $response
 * @property string $push_id
 * @property string $level
 * @property string $state
 * @property int $retry_times
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class TemuQueryPushErrorLog extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;

    public const STATE_PROCESSED = 'processed';
    public const STATE_UNTREATED = 'untreated';

    protected $fillable = [
        'user_id',
        'push_type',
        'host',
        'origin_host',
        'append',
        'request',
        'response',
        'push_id',
        'level',
        'state',
        'retry_times'
    ];

    protected $casts = [
        'request' => 'array',
        'response' => 'array',
        'append' => 'array'
    ];
}
