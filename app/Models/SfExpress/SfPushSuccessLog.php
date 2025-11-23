<?php

namespace App\Models\SfExpress;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class SfPushSuccessLog
 *
 * @package App\Models\SfExpress
 * @property int         $id
 * @property int         $user_id
 * @property string      $sf_company_code
 * @property string      $push_type
 * @property string      $host
 * @property string      $origin_host
 * @property array       $append
 * @property array       $request
 * @property array       $response
 * @property string|null $request_xml
 * @property string      $push_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class SfPushSuccessLog extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;


    protected $fillable = [
        'user_id',
        'sf_company_code',
        'push_type',
        'host',
        'origin_host',
        'append',
        'request',
        'response',
        'request_xml',
        'push_id'
    ];

    protected $casts = [
        'request'  => 'array',
        'response' => 'array',
        'append'   => 'array'
    ];
}
