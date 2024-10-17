<?php

namespace App;

use App\Services\Charge\Manager\BulkStorageBoxManager;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkWarehouseStorage $container
 */
class BulkStorageBox extends StorageBox implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'v2_warehouses_storage_boxes';
}
