<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use OwenIt\Auditing\Contracts\Auditable;

class DirectWarehouseEntry extends InboundOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'inbound_orders';

    protected static function orderIdPrefix()
    {
        return 'I';
    }

    public static function boot()
    {
        parent::boot();
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
