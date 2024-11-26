<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingPartlyManager;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;
use App\Services\Inventory\Manager\WarehouseEntryManager;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HasStateTable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Facades\DB;

/**
 * @deprecated
 * @property int $arrived_truck_count
 * @property Collection $boxes
 * @property bool $is_truck
 */
class BulkWarehouseEntryDeprecated extends InboundOrder implements Auditable
{

    protected $table = 'inbound_orders';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-entries.full-access",
            $currentWarehouse
        );
    }
}
