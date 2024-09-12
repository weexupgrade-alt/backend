<?php

namespace App\Models\Temu;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class TemuQueryPushErrorLog extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;

    protected $fillable = [
        'user_id',
        'push_type',
        'host',
        'origin_host',
        'append',
        'request',
        'response',
        'push_id',
        'level'
    ];

    protected $casts = [
        'request' => 'array',
        'response' => 'array',
        'append' => 'array'
    ];
}
