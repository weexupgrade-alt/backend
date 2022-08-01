<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkCommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'total_mounted_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class);
    }
}
