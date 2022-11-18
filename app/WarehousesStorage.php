<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Services\BusinessEvents\BusinessEventsContainer;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehousesStorage
 *
 * @property int $id
 * @property int $container_id 储位id
 * @property int|null $commodity_id 商品id
 * @property string|null $release_at 释放时间
 * @property int $warehouse_id 仓库id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $total_mounted_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehousesStorageCommodity[] $storageCommodity
 * @property-read int|null $storage_commodity_count
 * @property-read \App\Warehouse|null $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage query()
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereReleaseAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|WarehousesStorage whereWarehouseId($value)
 * @mixin \Eloquent
 * @property-read \App\Commodity|null $commodity
 */
class WarehousesStorage extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use \Rennokki\QueryCache\Traits\QueryCacheable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    protected $appends = ['total_mounted_count'];

    public function storageCommodity()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->orderBy("put_on_at", "asc");
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function getTotalMountedCountAttribute()
    {
        return $this->storageCommodity()->sum('mounted_count');
    }

    public static function currentTotalCount($containerId, $warehouseId = null)
    {
        $query = WarehousesStorageCommodity::query()->where('container_id', $containerId);

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        return $query->sum('mounted_count');
    }

    public static function findContainer($commodityId, $warehouseId)
    {
        return WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();
    }

    public static function tryHold($commodityId, $warehouseId, $count = 0)
    {
        if ($count == 0) {
            throw new InventoryException('货物数量为0, 不占用储位');
        }

        $commodity = Commodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $service = app('dispatch_service');
        // 判断该产品在该仓库是否已经占据了储位
        $container = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        // 该产品在该仓库已占储位；直接返回已占储位
        if ($container) {
            return $container;
        }

        // 该产品在该仓库还未占据储位；需向dispatch-service申请新的可用储位
        $commodityStorage = $service->getCommodityStorage($warehouseId);

        if (empty($commodityStorage)) {
            throw new InventoryException('没有更多的容器了');
        }

        $commmodityStorageIds = array_column($commodityStorage, 'container_id');
        $container = self::whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('container_id', $commmodityStorageIds)
            ->orderBy('id', 'asc')
            ->first();

        // dispatch-service也没有可用储位了
        if (is_null($container)) {
            throw new InventoryException('没有更多的容器了');
        }

        // 记录占用储位信息待复检请求使用
        BusinessEventsContainer::addCommodityHold([
            'id' => $container->id,
        ]);

        // 通知dispatch-service储位已占用
        $service->commodityStorageHold($warehouseId, $commodityId, $container->container_id);
        // 先在dispatch-service占用后，再在本地占用
        $container->commodity_id = $commodityId;
        $container->save();

        return $container;
    }

    public function tryRelease()
    {
        if ($this->storageCommodity()->sum('mounted_count') > 0) {
            return;
        }

        $this->commodity_id = null;
        $this->save();

        // 记录释放储位信息待复检请求使用
        BusinessEventsContainer::addCommodityReleases([
            'id' => $this->id,
        ]);

        // 通知dispatch-service释放储位
        $service = app('dispatch_service');
        $service->commodityStorageTouch($this->id,$this->warehouse_id,$this->container_id);
    }

    public function createWarehouseStorageCommodity($count, $changeMethod, $putOnAt = null)
    {
        if ($count == 0) {
            throw new LogicException("try to add zero items in warehouse storage.");
        }

        return WarehousesStorageCommodity::create([
            'container_id' => $this->container_id,
            'mounted_count' => $count,
            'put_on_at' => $putOnAt == null ? Carbon::now() : $putOnAt,
            'warehouse_id' => $this->warehouse_id,
            'source' => $changeMethod,
            'count' => $count,
            'mounted_count' => $count,
            'commodity_id' => $this->commodity_id,
            'user_id' => $this->commodity->user_id
        ]);
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.warehouse-storages.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();
    }
}
