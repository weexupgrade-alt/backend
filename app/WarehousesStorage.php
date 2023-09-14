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
 * @property int $maxcount 最大存放数量
 * @property string $storage_area 储位区域：流通区|密集区
 * @property bool $for_shipping
 */
class WarehousesStorage extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use \Rennokki\QueryCache\Traits\QueryCacheable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public const AVAILABLE_STATUS_OCCUPY = 'occupy'; // 储位被占据
    public const AVAILABLE_STATUS_NOT_OCCUPY = 'not_occupy'; // 储位未被占据

    public const CAPACITY_STATUS_FULL = 'full'; // 储位已满
    public const CAPACITY_STATUS_NOT_FULL = 'not_full'; // 没有装满
    public const CAPACITY_STATUS_EMPTY = 'empty'; // 储位为空
    public const CAPACITY_STATUS_OVERSHOOT = 'overshoot'; // 储位超放

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    protected $appends = [
        'total_mounted_count',
    ];

    public function getAvailableStatusName()
    {
        return [
            self::AVAILABLE_STATUS_OCCUPY => '储位被占据',
            self::AVAILABLE_STATUS_NOT_OCCUPY => '储位未被占据',
        ];
    }

    public function getCapacityStatusName()
    {
        return [
            self::CAPACITY_STATUS_FULL => '储位已满',
            self::CAPACITY_STATUS_NOT_FULL => '储位未满',
            self::CAPACITY_STATUS_EMPTY => '储位为空',
            self::CAPACITY_STATUS_OVERSHOOT => '储位超放',
        ];
    }

    /**
     * 储位是否被占据的状态
     * @return string occupy：储位被占据， not_occupy：储位未被占据
     */
    public function getAvailableStatus(): string
    {
        // 查看是否有批次占用此储位，并且还未释放的
        $exists = WarehousesStorageCommodity::query()
            ->where('container_id', $this->container_id)
            ->where('warehouse_id', $this->warehouse_id)
            ->whereNull('released_at')
            ->exists();

        if ($exists) {
            // 还存在有批次占用
            return self::AVAILABLE_STATUS_OCCUPY;
        }
        // 没有批次占用
        return self::AVAILABLE_STATUS_NOT_OCCUPY;
    }

    /**
     * 储位当前容量状态
     * @return string 容量状态：full 储位已满， not_full 储位未满， empty 储位为空
     */
    public function getCapacityStatus(): string
    {
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        $residue = $maxcount - $totalMountedCount;

        if ($totalMountedCount == 0 && $maxcount == 0) {
            // 同时都为0，这返回储位为空
            return self::CAPACITY_STATUS_EMPTY;
        }
        if ($residue > 0) {
            // 未满
            return self::CAPACITY_STATUS_NOT_FULL;
        }
        if ($residue == 0) {
            // 已满
            return self::CAPACITY_STATUS_FULL;
        }
        return self::CAPACITY_STATUS_OVERSHOOT;
    }

    /**
     * 获取储位可继续存放数量
     * @return int
     */
    public function getStashCount(): int
    {
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        return $maxcount - $totalMountedCount;
    }

    /**
     * 查看储位是否未满
     * @return bool true 储位未满，  false 储位已满
     */
    public function isNotFull(): bool
    {
        return in_array($this->getCapacityStatus(), [
            self::CAPACITY_STATUS_NOT_FULL,
            self::CAPACITY_STATUS_EMPTY,
        ]);
    }

    /**
     * 设置储位为可发货储位
     * @param bool $isForShipping true：设置当前储位为可发货储位， false：设置当前储位是不可发货储位
     * @return void
     */
    public function setForShippingValue(bool $isForShipping): void
    {
        $this->for_shipping = $isForShipping;
        $this->save();
    }

    /**
     * 设置储位最大发货数量
     * @param int $count
     * @return void
     */
    public function setMaxCount(int $count): void
    {
        $this->maxcount = $count;
        $this->save();
    }

    public function storageCommodity()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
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

        // 如果是流通区，且存在未释放的密集区储位，不释放
        if ($this->storage_area == Warehouse::AREA_RACK) {
            $exists = WarehousesStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $this->commodity_id)
                ->exists();
            if ($exists) {
                return;
            }
        }

        $this->commodity_id = null;
        $this->save();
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
            'commodity_id' => $this->commodity_id,
            'user_id' => $this->commodity->user_id
        ]);
    }


    /**
     * @param int $commodityId
     * @param int $warehouseId
     * @param string $area
     * 获取特定仓库特定产品特定区域的所有储位
     */
    public static function getContainersByArea($commodityId, $warehouseId, string $area)
    {
        $containers = self::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $area)
            ->orderBy('id', 'asc')
            ->get();
        return $containers;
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
