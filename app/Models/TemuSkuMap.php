<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class TemuSkuMap extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $fillable = [
        'user_id',           // 用户id
        'skus',              // sku列表
        'cw_custom_code'    // 货主code
    ];

    protected $casts = [
        'skus' => 'array',
    ];

}
