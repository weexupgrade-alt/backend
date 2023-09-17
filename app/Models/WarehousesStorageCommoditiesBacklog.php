<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorageCommoditiesBacklog extends Model implements Auditable
{
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'status',
        'source',
        'source_id',
        'container_id',
        'commodity_id',
        'warehouse_id',
        'batch_id',
        'count',
        'is_location_last_storage',
        'put_on_at',
        'serial_number',
    ];

    protected $casts = [
        'put_on_at' => 'datetime',
    ];
}
