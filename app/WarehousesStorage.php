<?php

namespace App;

use App\Exceptions\InventoryException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorage extends WarehouseStorageArea implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    public static $rawConfig = 'rack';

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
    ];

    public function storageCommidty()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id');
    }

    public function warehouse() {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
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


    public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null)
    {
        try {
            $res = [];
            $container = self::assignContainer($commodityId, $warehouseId, $count, $changeMethod, $remark, $res);
        } catch (InventoryException $e) {
            return [
                'container_id' => null,
                'attempt_count' => $count,
                'unfitting_count' => $count,
                'fitting_count' => 0,
            ];
        }


        // if ($count > $maxCountContainerCanHold) {
        //     //要上架的数量大于能放置的总数量
        //     $unfitting_count = $count - $maxCountContainerCanHold;
        //     $fitting_count = $maxCountContainerCanHold;

        //     $res['unfitting_count'] = $unfitting_count;
        //     $res['fitting_count'] = $fitting_count;
        // } else {
        //     $res['fitting_count'] = $count;
        // }

        // $container->addCount($res['fitting_count'], $changeMethod, $remark);
        return $container;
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
    public static function assignContainer($commodityId, $warehouseId, $count = 0, $changeMethod, $remark, $res)
    {
        $maxContainerCanHold = static::maxContainerHoldCount($commodityId);

        if ($maxContainerCanHold == 0) {
            throw new InventoryException('容器放不下产品');
        }

        $commodity = Commodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $rakeBox = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        //储位中的商品数量
        $storageCount = $rakeBox->storageCommidty->sum('count') ?? 0;
        //储位剩余最大存储量
        $maxCountContainerCanHold = $maxContainerCanHold -$storageCount;

        //box不存在或者储位剩余最大存储量为0则分配新储位
        if (is_null($rakeBox) || $maxCountContainerCanHold <= 0) {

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

            //分配新储位后 重置储位剩余最大存储量
            $maxCountContainerCanHold = $maxContainerCanHold;
        }


        $rakeBox->commodity_id = $commodity->id;
        $rakeBox->save();

        //计算剩余量
        $leftCount = $maxCountContainerCanHold - $count > 0 ? 0 : $count - $maxCountContainerCanHold;

        $putOnCount =  $maxCountContainerCanHold - $count > 0 ? $count : $maxCountContainerCanHold;
        //入库日志
        $rakeBox->addCount($putOnCount, $changeMethod, $remark);

        //产品上架 记录储位 数量 上架时间
        $data = WarehousesStorageCommodity::create([
            'container_id' => $rakeBox->container_id,
            'count' => $putOnCount,
            'put_on_at' => Carbon::now(),
        ]);

        $res[] = ['container_id' => $rakeBox->container_id, 'fitting_count' => $data->count];


        // self::cacheStorageResult($data);
        //如果剩余数量为0 则退出
        if ($leftCount  ==  0) {
            return $res;
        }
        //继续为剩余商品分配储位
        return self::assignContainer($commodityId, $warehouseId, $leftCount, $changeMethod, $remark, $res);
    }

    //缓存上架信息
    public static function cacheStorageResult($data){
       // $key = 'commodity_storage_cache_' .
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
