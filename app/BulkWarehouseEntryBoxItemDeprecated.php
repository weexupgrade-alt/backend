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
 * @deprecated
 * @property InboundOrder $entry
 */
class BulkWarehouseEntryBoxItemDeprecated extends WarehouseEntryBoxItem implements Auditable
{
    protected $table = 'inbound_order_box_items';
}
