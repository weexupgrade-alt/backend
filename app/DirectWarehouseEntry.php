<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @deprecated
 */
class DirectWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'v2_warehouse_entries';

    protected static function orderIdPrefix()
    {
        return 'I';
    }

    public static function boot()
    {
        parent::boot();
        self::observe(CreateDataTypeObserver::class);

        Helper::deprecatedLog('DirectWarehouseEntry');
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
