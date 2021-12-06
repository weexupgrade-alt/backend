<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;


class WarehousesStorageCommodity extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'container_id',
        'count',
        'put_on_at',
        'warehouse_id',
    ];

    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'container_id');
    }
}
