<?php

namespace App;

use App\Auditors\CommodityAuditor;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\RobotTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property Collection $storageItems
 * @property int $return_scan
 * @property mixed $in_stock_count_detail
 * @property mixed $in_stock_count
 * @property mixed $has_container_rack
 * @property mixed $container_rack
 * @property mixed $has_container_stack
 * /
 */
class BulkCommodity extends Commodity implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

//    protected $table = 'v2_commodities';
    protected $table = 'unique_commodities';

    /**
     * @todo 保留此方法。由于可能存在历史的关联数据，所以暂时先保留此方法。
     * @return \Illuminate\Database\Eloquent\Relations\MorphMany
     */
    public function warehouseLogs()
    {
        return $this->morphMany(BulkWarehouseInventoryLog::class, 'logable');
    }

    /**
     * @todo 暂时先保留此方法。由于可能存在历史数据，所以暂时先保留此方法。
     * @param $currentWarehouse
     * @return mixed
     */
    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-commodities.full-access",
            $currentWarehouse
        );
    }
}
