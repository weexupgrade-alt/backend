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

    public static $rawConfig = 'rack';

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    protected $appends = ['count'];


    public function storageCommidty()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->orderBy("put_on_at");
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @return mixed
     * @author wuhuaji
     * 通过 $commodityId / $warehouseId 找到对应的储位
     */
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

    public function getCountAttribute()
    {
        return $this->storageCommidty()->sum('mounted_count');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }


    public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        try {

            $container = self::assignContainer($commodityId, $warehouseId, $count, $changeMethod, $remark);
        } catch (InventoryException $e) {
            return [
                'container_id' => null,
                'attempt_count' => $count,
                'unfitting_count' => $count,
                'fitting_count' => 0,
            ];
        }

        $res = [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];

        $container->addCount($count, $changeMethod, $remark, $putOnAt);
        return $res;
    }

        /**
     * 判断rake是否已占满
     *
     * @return boolean
     */
    public static function allContainersHasBeenTaken()
    {
        //没有空闲的容器了
        return self::whereNull('commodity_id')->count() == 0;
    }

    /**
     * 给商品ID分配ContainerId
     * @param $commodityId
     *
     * @throws InventoryException
     * @return \App\WarehouseStorageRake
     */
    public static function assignContainer($commodityId, $warehouseId, $count = 0, $changeMethod, $remark)
    {

        $commodity = Commodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $container = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        if (is_null($container)) {

            if ($count == 0) {
                throw new InventoryException('货物数量为0, 不占用储位');
            }

            //通过dispatch-service获取可用储位
            $service = app('dispatch_service');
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

            if (is_null($container)) {
                throw new InventoryException('没有更多的容器了');
            }
        }


        $container->commodity_id = $commodity->id;
        $container->save();

        //记录占用储位信息待复检请求使用
        $data = [
            'id' => $container->id,
        ];
        BusinessEventsContainer::addCommodityHold($data);

        //通知dispatch-service储位已占用
        $service = app('dispatch_service');
        $service->commodityStorageHold($warehouseId, $commodityId, $container->container_id);
        return $container;
    }


    public static function rawConfig()
    {
        return config('warehouse.storage_areas.rack');
    }


        /**
     * 计算容器能存放对应商品的最大数量
     *
     * @param $commodityId
     *
     * @return integer
     */
    public static function maxContainerHoldCount($commodityId)
    {
        $commodity = Commodity::query()->withoutGlobalScope(
            \App\Scopes\DataAccessScope::class
        )->find($commodityId);
        $volumeOfCommodity = $commodity->volume();
        $volumeOfContainer = static::volumeOfContainer();
        return intval(floor($volumeOfContainer / $volumeOfCommodity));
    }

    /**
     * 剩余的可放置数量
     *
     * @param $commodityId
     *
     * @return integer
     */
    public function remainingHoldCount($commodityId, $count)
    {
        $maxCount = static::maxContainerHoldCount($commodityId);

        return $maxCount - $count <= 0 ? 0 : $maxCount - $count;
    }

    public function empty()
    {
        return is_null($this->commodity_id) || $this->count == 0;
    }

    /**
     * 容器容量
     */
    public static function volumeOfContainer()
    {
        return static::rawConfig()['container_volume'];
    }


    public function tryRelease()
    {

        if ($this->storageCommidty()->sum('mounted_count') > 0) {
            return;
        }

        $this->commodity_id = null;
        $this->save();

        //记录释放储位信息待复检请求使用
        $data = [
            'id' => $this->id,
            ];
        BusinessEventsContainer::addCommodityReleases($data);
        //通知dispatch service释放储位
        $service = app('dispatch_service');
        $service->commodityStorageTouch($this->id);
    }
}
