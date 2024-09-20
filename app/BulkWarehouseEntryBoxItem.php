<?php

namespace App;

use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use Carbon\Carbon;
use App\Traits\HasSnowflakePrimary;
use App\Exceptions\LogicException;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkWarehouseEntry $entry
 */
class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    protected $table = 'v2_warehouse_entry_box_items';
}
