<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\Manager\BulkScatteredPutAwayManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int|null $commodity_id
 * @property int|string $containerId
 * @property bool $is_transport
 * @property Collection|null $storageBoxes
 * @deprecated 需要作废
 */
class BulkWarehouseStorageDeprecated extends WarehouseStorage
{
    // 设置表名
    protected $table = 'warehouse_storages';

    public function bulkWarehouseLogs()
    {
        return $this->morphMany(WarehouseInventoryLog::class, 'logable');
    }

    /**
     * @deprecated 废弃
     * @param $commodityId
     * @param $warehouseId
     * @param $addCount
     * @param $logMeta
     * @return void
     * @throws \Exception
     */
    public static function scatterPutawayWithNewContainer($commodityId, $warehouseId, $addCount, $logMeta)
    {
        try {
            $commodity = Commodity::findOrFail($commodityId);
            $warehouse = Warehouse::findOrFail($warehouseId);

            \DB::transaction(function () use ($commodity, $warehouse, $addCount, $logMeta) {

                $putOnAt = Carbon::now();

                $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
                    [
                        'commodity' => $commodity,
                        'count' => $addCount
                    ],
                    $warehouse->id,
                    WarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                    null,
                    false,
                    false
                );

                //创建上架批次记录
                $storageBatch = new PutawayWarehouseStorageBatch();
                $storageBatch->user_id = $bulkWarehouseBox->userId();
                $storageBatch->warehouse_id = $bulkWarehouseBox->warehouseId();
                $storageBatch->source = $bulkWarehouseBox->sourceFrom();
                $storageBatch->source_id = null;
                $storageBatch->put_at = $putOnAt;
                $storageBatch->save();

                $bulkWarehouseBox->setMeta('storageBatch', $storageBatch);
                $bulkWarehouseBox->setMeta('commodity', $commodity);

                $inventoryManager = new BulkScatteredPutAwayManager($bulkWarehouseBox);
                $logMeta['storageBatch'] = $storageBatch->id;
                $inventoryManager->setMeta($logMeta);
                $inventoryManager->doInventory();
            });
        } catch (\Exception $e) {
            throw $e;
        }
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.bulk-warehouse-storages.full-access',
            $currentWarehouse
        );
    }
}
