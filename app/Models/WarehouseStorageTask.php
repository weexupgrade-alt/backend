<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseStorageTask extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    protected $guarded = [];

    public const STATUS_STARTING = 'starting';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REJECTED = 'rejected';

    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered_put_away';
    public const SOURCE_COMMODITIES_CHANGE_TYPE = 'commodities_change_type';
    public const SOURCE_BULK_COMMODITY_CHANGE_TYPE = 'bulk_commodity_change_type';
    public const SOURCE_STACK_COMMODITIES_TRANSFER = 'stack_commodities_transfer';
    public const SOURCE_RACK_COMMODITIES_TRANSFER = 'rack_commodities_transfer';
    public const SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'outbound_rack_commodities_transfer';


    public function log()
    {
        return $this->hasOne(WarehouseStorageTaskLog::class);
    }
}
