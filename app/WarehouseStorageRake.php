<?php

namespace App;

use App\Exceptions\InventoryException;
use DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseStorageRake
 *
 * @property int $container_id
 * @property int|null $commodity_id
 * @property int|null $count
 * @property int|null $lock_placeholder_count
 * @property string|null $lock_placeholder_release_at
 * @property string|null $release_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property int $id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity|null $commodity
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereLockPlaceholderCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereLockPlaceholderReleaseAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereReleaseAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseStorageRake whereWarehouseId($value)
 * @mixin \Eloquent
 */
class WarehouseStorageRake extends WarehouseStorageArea implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public static $rawConfig = 'rack';
    protected $table = 'warehouse_storage_rakes';

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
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
        $commodity = Commodity::find($commodityId);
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
    public function remainingHoldCount($commodityId)
    {
        $maxCount = static::maxContainerHoldCount($commodityId);
        $count = $this->count;

        return $maxCount - $count;
    }

    public function empty()
    {
        return is_null($this->commodity_id) || $this->count == 0;
    }

    public function releaseContainer()
    {
        if ($this->count > 0) {
            throw new InventoryException('还有货物 无法释放');
        }

        $this->commodity_id = null;
        $this->count = null;
        $this->save();
    }

    /**
     * 容器容量
     */
    public static function volumeOfContainer()
    {
        return static::rawConfig()['container_volume'];
    }

    public static function putAway(
        $commodityId,
        $warehouseId,
        $count,
        $changeMethod,
        $remark = null
    ) {
        try {
            $container = self::assignContainer($commodityId, $warehouseId, $count);
        } catch (InventoryException $e) {
            return [
                'container_id' => null,
                'attempt_count' => $count,
                'unfitting_count' => $count,
                'fitting_count' => 0,
            ];
        }

        $maxCountContainerCanHold = $container->remainingHoldCount(
            $commodityId
        );

        $res = [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
        ];

        if ($count > $maxCountContainerCanHold) {
            //要上架的数量大于能放置的总数量

            $unfitting_count = $count - $maxCountContainerCanHold;
            $fitting_count = $maxCountContainerCanHold;

            $res['unfitting_count'] = $unfitting_count;
            $res['fitting_count'] = $fitting_count;
        } else {
            $res['fitting_count'] = $count;
        }

        $container->addCount($res['fitting_count'], $changeMethod, $remark);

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
    public static function assignContainer($commodityId, $warehouseId, $count = 0)
    {
        $maxContainerCanHold = WarehouseStorageRake::maxContainerHoldCount(
            $commodityId
        );
        
        if ($maxContainerCanHold == 0) {
            throw new InventoryException('容器放不下商品');
        }

        $commodity = Commodity::find($commodityId);
        $rakeBox = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->first();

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

            $rakeBox->commodity_id = $commodity->id;
            $rakeBox->save();
        }

        return $rakeBox;
    }

    public static function rawConfig()
    {
        return config('warehouse.storage_areas.rack');
    }
}
