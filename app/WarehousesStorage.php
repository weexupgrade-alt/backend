<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Models\WarehousesStorageCommoditiesBacklog;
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
        'can_count',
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

    public function getCanCountAttribute()
    {
        return $this->getStashCount();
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

    /**
     * 仓库管理人员传递的储位上架数据，进行一个数据合理性的判断
     * @param $shelvesData
     * @param $warehouseId
     * @return void
     */
    public static function tryHoldJudge($shelvesData, $warehouseId)
    {
        /**
         * 1. 不是首次上架如果摆放了流通区，那么查看是否有密集区，如果有报错
         * 2. 不可以占用多个流通区
         * 3. 传递的储位 和储位区域要能对应的上
         * 4. 同个储位不能占用多个商品
         * 5. 上架的商品数量 + 储位已有的数量 不能大于储位容量
         * 6. 如果是首次上架，那么记录上架区域
         */
        // 方便排查商品是否占用了两个流通区
        $commodityAndArea = [];
        // 商品首次上架 记录发货区域
        $firstCommodityAndArea = [];
        foreach ($shelvesData as $shelves) {
            $containerId = $shelves['container_id'];
            $commodityId = $shelves['commodity_id'];
            $storageArea = $shelves['storage_area'];
            $maxcount = intval($shelves['maxcount']);
            $count = intval($shelves['count']);
            $sku = $shelves['SKU'];

            // 查询提交的储位是否在系统内
            $container = WarehousesStorage::query()
                ->where('container_id', $containerId)
                ->where('warehouse_id', $warehouseId)
                ->first();
            if (empty($container)) {
                throw new InventoryException('提交的储位：' . $containerId . '，不存在于系统内');
            }
            if ($container->storage_area != $storageArea) {
                throw new InventoryException($containerId . '；提交的储位区域信息和对应储位不匹配');
            }
            // 储位有商品记录了，查看和现在准备上的商品是否一致。
            if (!empty($container->commodity_id)) {
                if ($container->commodity_id != $commodityId) {
                    throw new InventoryException($containerId . '，此储位已经有其他商品了');
                }
                if (($container->total_mounted_count + $count) > $maxcount) {
                    throw new InventoryException($containerId . '，储位容量不足，储位已有数量：' . $container->total_mounted_count . '，请增大储位容量');
                }
            } else {
                // 首次上架，记录发货区域
                $firstCommodityAndArea[$commodityId][] = $storageArea;
            }
            // 如果上架的是流通区，那么要判断当前商品是否占用的有密集区，如果占用的有密集区那么则报错
            if ($container->storage_area == Warehouse::AREA_RACK) {
                $containerStack = WarehousesStorage::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('commodity_id', $commodityId)
                    ->where('storage_area', $storageArea)
                    ->exists();
                if ($containerStack) {
                    throw new InventoryException('SKU：' . $sku . '，此商品有密集区储位，不可以上架流通区');
                }
                // 如果占用的是流通区，那么判断此商品是否占据过流通区，不可占据多个流通区
                $containerRack = WarehousesStorage::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('commodity_id', $commodityId)
                    ->where('storage_area', $storageArea)
                    ->where('container_id', '!=', $containerId)
                    ->exists();
                if ($containerRack) {
                    throw new InventoryException('SKU：' . $sku . '，此商品已经有流通区储位，不能开通新的流通区');
                }
            }
            // 记录下商品对应的上架区域，方便一会判断是否有一个商品上架多个流通区的情况
            $commodityAndArea[$commodityId][] = $storageArea;
        }
        // 判断同一个商品是否占用了多个流通区
        foreach ($commodityAndArea as $item) {
            $counted = array_count_values($item);
            if (isset($counted[Warehouse::AREA_RACK]) && $counted[Warehouse::AREA_RACK] > 1) {
                throw new InventoryException('一个SKU不可以上架多个流通区');
            }
        }
        // 记录商品发货区域
        foreach ($firstCommodityAndArea as $commodityId => $item) {
            $storageArea = in_array(Warehouse::AREA_RACK, $item) ? Warehouse::AREA_RACK : Warehouse::AREA_STACK;

            // 进行保存
            $model = new WarehouseCommoditiesArea();
            $model->warehouse_id = $warehouseId;
            $model->storage_area = $storageArea;
            $model->commodity_id = $commodityId;
            $model->save();
        }
    }

    public static function tryHold($commodityId, $warehouseId, $count = 0, $containerId = null)
    {
        if ($count == 0) {
            throw new InventoryException('货物数量为0, 不占用储位');
        }

        // 拿取需要上架的储位
        $container = self::query()
            ->where('container_id', $containerId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        // 记录占用储位信息待复检请求使用
        BusinessEventsContainer::addCommodityHold([
            'id' => $container->id,
        ]);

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

    public function createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $putOnAt = null)
    {
        if ($count == 0) {
            throw new LogicException("try to add zero items in warehouse storage.");
        }

        return WarehousesStorageCommodity::create([
            'storage_area' => $storageArea,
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
//    public static function getContainersByArea($commodityId, $warehouseId, string $area)
//    {
//        $containers = self::where('commodity_id', $commodityId)
//            ->where('warehouse_id', $warehouseId)
//            ->where('storage_area', $area)
//            ->orderBy('id', 'asc')
//            ->get();
//        return $containers;
//    }

    public function backlogs()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'warehouses_storages_id')
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }

    /**
     * 统计当前仓库，待下架的数量
     */
    public function updateLockCount()
    {
        $this->lock_count = $this->backlogs()->sum('count');
        $this->save();
    }


    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $count
     * 生成下架方案
     * @wuhuaji_notice 先根据订单的需求来生成，其他也许还不完全适用这里的逻辑
     */
    public static  function generateBacklog($commodityId, $warehouseId, $storageArea, $count, $sourceId, $source)
    {
        $containers = self::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $storageArea)
            ->whereNotNull('take_batch_id')
            ->orderBy('take_batch_time', 'asc')
            ->get();

        Helper::writeLog('backlog', "generateBacklog: commodityId: " . $commodityId
            . " warehouseId: " . $warehouseId . " storageArea: " . $storageArea
            . " count: " . $count . " sourceId: " . $sourceId . " source: " . $source);
        Helper::writeLog('backlog', $containers);
        Helper::writeLog('backlog', self::where('commodity_id', $commodityId)->get());
        if ($containers->isEmpty()){
            throw new InventoryException('没有可用的储位');
        }

        foreach ($containers as $container){
            $batches = $container->storageCommodity()
                ->where('mounted_count', '>', 0)
                ->where('put_on_at', '>=', $container->take_batch_time)
                ->get();
            Helper::writeLog('backlog', $batches);
            foreach ($batches as $batch){
                $available = $batch->mounted_count - $batch->backlogsDraft()->sum('count');
                Helper::writeLog('backlog', "available: " . $available);
                if ($available > 0){
                    $backlog = new WarehousesStorageCommoditiesBacklog([
                        'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
                        'source' => $source,
                        'source_id' => $sourceId,
                        'warehouses_storages_id' => $container->id,
                        'container_id' => $container->container_id,
                        'commodity_id' => $commodityId,
                        'warehouse_id' => $warehouseId,
                        'batch_id' => $batch->id,
                        'count' => min($available, $count),
                        /**
                         * @wuhuaji_notice 要不要设置: is_location_last_storage 和 serial_number ?
                         * 暂时设置一个值，后面如果真需要再想办法拿到正确的值
                         */
                        'is_location_last_storage' => false,
                        'serial_number' => 1,
                        'put_on_at' => $batch->put_on_at,
                    ]);
                    Helper::writeLog('backlog', $backlog);
                    $backlog->save();
                    $count -= $backlog->count;
                    if ($count <= 0){
                        break 2;
                    }
                }
            }
        }
    }

    public static function cancelBackLog($commodityId, $warehouseId, $sourceId)
    {
        $logs = WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
            'source_id' => $sourceId,
        ])->get();
        Helper::writeLog('backlog', 'cancel_backlog'. $commodityId . " " . $warehouseId . " " . $sourceId);
        Helper::writeLog('backlog', $logs);

        foreach ($logs as $log){
            $log->status = WarehousesStorageCommoditiesBacklog::STATUS_CANCEL;
            $log->save();
            $container = $log->container;
            if ($container->take_batch_time > $log->put_on_at){
                $container->take_batch_time = $log->put_on_at;
                $container->take_batch_id = $log->batch_id;
                $container->save();
            }
        }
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
