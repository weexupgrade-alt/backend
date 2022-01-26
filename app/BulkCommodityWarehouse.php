<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use Kra8\Snowflake\HasSnowflakePrimary;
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
        'storage_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class);
    }
}
