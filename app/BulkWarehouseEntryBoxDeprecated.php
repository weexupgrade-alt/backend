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
class BulkWarehouseEntryBoxDeprecated extends InboundOrderBox implements Auditable
{
    protected $table = 'inbound_order_boxes';
}
