<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Services\BusinessEvents\BusinessEventsContainer;
use OwenIt\Auditing\Contracts\Auditable;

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
    public function remainingHoldCount($commodityId)
    {
        $maxCount = static::maxContainerHoldCount($commodityId);

        return $maxCount - $this->count <= 0 ? 0 : $maxCount - $this->count;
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

        //通知dispatch-service释放小包储位
        $service = app('dispatch_service');
        $service->commodityStorageRelease($this->warehouse_id, $this->container_id);
    }

    /**
     * 容器容量
     */
    public static function volumeOfContainer()
    {
        return static::rawConfig()['container_volume'];
    }

    public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null)
    {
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

        $maxCountContainerCanHold = $container->remainingHoldCount($commodityId);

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
        $maxContainerCanHold = WarehouseStorageRake::maxContainerHoldCount($commodityId);

        if ($maxContainerCanHold == 0) {
            throw new InventoryException('容器放不下产品');
        }

        $commodity = Commodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $rakeBox = self::where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (is_null($rakeBox)) {
            if ($count == 0) {
                throw new InventoryException('货物数量为0, 不占用储位');
            }

            //如果没有找到已存在储位，则通过DispatchService申请新储位
            $service = app('dispatch_service');
            $commmodityStorage = $service->getCommodityStorage($warehouseId);
            if (empty($commmodityStorage)) {
                throw new InventoryException('没有更多的容器了');
            }

            $commmodityStorageIds = array_column($commmodityStorage, 'container_id');
            $rakeBox = self::whereNull('commodity_id')
                ->where('warehouse_id', $warehouseId)
                ->whereIn('container_id', $commmodityStorageIds)
                ->first();

            if (is_null($rakeBox)) {
                throw new InventoryException('没有更多的容器了');
            }

            //保存储位占用信息
            $rakeBox->commodity_id = $commodity->id;
            $rakeBox->save();

            //通知DispatchService储位已占用
            $commmodityStorage = $service->commodityStorageHold($warehouseId, $commodityId, $rakeBox->container_id);

            //记录占用储位信息待复检请求使用
            $data = [
                'id' => $rakeBox->id,
                'container_id' => $rakeBox->container_id,
                'warehouse_id' => $rakeBox->warehouse_id,
                'commodity_id' => $rakeBox->commodity_id,
            ];
            BusinessEventsContainer::addCommodityHold($data);
        }

        return $rakeBox;
    }

    public static function rawConfig()
    {
        return config('warehouse.storage_areas.rack');
    }
}
