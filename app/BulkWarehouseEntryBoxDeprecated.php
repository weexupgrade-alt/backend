<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @deprecated
 */
class BulkWarehouseEntryBoxDeprecated extends WarehouseEntryBox implements Auditable
{
    protected $table = 'warehouse_entry_boxes';
}
