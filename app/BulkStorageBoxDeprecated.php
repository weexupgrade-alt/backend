<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkWarehouseStorage $container
 * @deprecated 需要作废
 */
class BulkStorageBoxDeprecated extends WarehouseStorageBox implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'warehouse_storage_boxes';
}
