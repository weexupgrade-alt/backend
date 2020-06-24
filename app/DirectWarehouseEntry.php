<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

class DirectWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'warehouse_entries';

    protected static function orderIdPrefix()
    {
        return 'I';
    }
}
