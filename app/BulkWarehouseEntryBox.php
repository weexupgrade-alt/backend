<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBox extends WarehouseEntryBox implements Auditable
{
    protected $table = 'v2_warehouse_entry_boxes';
}
