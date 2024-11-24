<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property WarehouseStorageBox $box
 * @deprecated 需要作废
 */
class BulkStorageBoxItemDeprecated extends WarehouseStorageBoxCommodity implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'warehouses_storage_box_commodities';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
