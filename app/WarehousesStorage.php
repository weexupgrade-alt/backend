<?php

namespace App;

use App\Exceptions\InventoryException;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorage extends WarehouseStorageArea implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public static $rawConfig = 'rack';

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    protected $appends=['count'];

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

    /**
     * @param $commodityId
     * @param $warehouseId
     * @return mixed
     * @author wuhuaji
     * 通过 $commodityId / $warehouseId 找到对应的储位, 并把小包存储详情查出
     */
    public static function findContainerWithCommodities($commodityId, $warehouseId)
    {
        return WarehousesStorage::with("storageCommidty")->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();
    }


    public function storageCommidty()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
             ->where('warehouse_id', $this->warehouse_id)
            ->orderBy("put_on_at");
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function commodity() {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function getCountAttribute() {
            \Log::info('commodity:' .var_export($this->storageCommidty()->get()->toArray(), true));
            return $this->storageCommidty()->sum('count');
    }



    // public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null)
    // {
    //     try {
    //         $container = self::assignContainer($commodityId, $warehouseId, $count);
    //     } catch (InventoryException $e) {
    //         return [
    //             'container_id' => null,
    //             'attempt_count' => $count,
    //             'unfitting_count' => $count,
    //             'fitting_count' => 0,
    //         ];
    //     }

    //     $maxCountContainerCanHold = $container->remainingHoldCount($commodityId, $count);

    //     $res = [
    //         'container_id' => $container->container_id,
    //         'attempt_count' => $count,
    //     ];

    //     if ($count > $maxCountContainerCanHold) {
    //         //要上架的数量大于能放置的总数量
    //         $unfitting_count = $count - $maxCountContainerCanHold;
    //         $fitting_count = $maxCountContainerCanHold;

    //         $res['unfitting_count'] = $unfitting_count;
    //         $res['fitting_count'] = $fitting_count;
    //     } else {
    //         $res['fitting_count'] = $count;
    //     }

    //     $container->addCount($res['fitting_count'], $changeMethod, $remark);

    //     return $res;
    // }


    public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null)
    {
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
        // $maxContainerCanHold = static::maxContainerHoldCount($commodityId);

        // if ($maxContainerCanHold == 0) {
        //     throw new InventoryException('容器放不下产品');
        // }

        $commodity = Commodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $rakeBox = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        // //储位中的商品数量
        // $storageCount = $rakeBox->storageCommidty->sum('count') ?? 0;
        // //储位剩余最大存储量
        // $maxCountContainerCanHold = $maxContainerCanHold -$storageCount;

        //box不存在或者储位剩余最大存储量为0则分配新储位
        // if (is_null($rakeBox) || $maxCountContainerCanHold <= 0) {
        if (is_null($rakeBox)) {

            if ($count == 0) {
                throw new InventoryException('货物数量为0, 不占用储位');
            }

            $rakeBox = self::whereNull('commodity_id')
                ->where('warehouse_id', $warehouseId)
                ->orderBy('container_id', 'asc')
                ->first();

            if (is_null($rakeBox)) {
                throw new InventoryException('没有更多的容器了');
            }

            // //分配新储位后 重置储位剩余最大存储量
            // $maxCountContainerCanHold = $maxContainerCanHold;
        }


        $rakeBox->commodity_id = $commodity->id;
        $rakeBox->save();

        // //计算剩余量
        // $leftCount = $maxCountContainerCanHold - $count > 0 ? 0 : $count - $maxCountContainerCanHold;

        // $putOnCount =  $maxCountContainerCanHold - $count > 0 ? $count : $maxCountContainerCanHold;
        return $rakeBox;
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

    public function releaseContainer()
    {
        $count = $this->storageCommidty->sum('count');
        if ($count > 0) {
            throw new InventoryException('还有货物 无法释放');
        }

        $this->storageCommidty->update(['commodity_id' => null, 'count' => null]);
    }

    /**
     * 容器容量
     */
    public static function volumeOfContainer()
    {
        return static::rawConfig()['container_volume'];
    }
}
