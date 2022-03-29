<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Services\BusinessEvents\BusinessEventsContainer;
use App\Services\Lock\SimpleRoughLock;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorage extends WarehouseStorageArea implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    protected $appends = ['total_count'];

    public function storageCommodity()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->orderBy("put_on_at");
    }

    public static function findContainer($commodityId, $warehouseId)
    {
        return WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public static function currentTotalCount($containerId, $warehouseId = null)
    {
        $query = WarehousesStorageCommodity::query()->where('container_id', $containerId);

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        return $query->sum('mounted_count');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public static function allContainersHasBeenTaken()
    {
        return self::whereNull('commodity_id')->count() == 0;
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
        $service->commodityStorageTouch($this->id);
    }
}
