<?php

namespace App\Services\Inventory\StorageManager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Warehouse;
use App\WarehousesStorage;

/**
 * 商品储位推荐管理
 * @property int $commodityId 商品id
 * @property int $warehouseId 仓库id
 * @property int $count 存储数量
 * @property string $warehouseArea 发货/存储区域 只有首次上架才考虑此函数
 */
class ShelvesManager
{
    public int $commodityId;
    public $commodity;
    public int $warehouseId;
    public string $warehouseArea;
    public int $count;

    private StorageManager $storageManage;
    private $commodityStorageInfo;

    public function __construct(int $commodityId, int $warehouseId, int $count, $warehouseArea = null)
    {
        if (!empty($warehouseArea)) {
            if (!in_array($warehouseArea, Warehouse::getAreaList())) {
                throw new LogicException('新商品上架必须填写存储区域');
            }
        }
        // 查看商品是否存在
        $commodity = Commodity::query()
            ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
            ->where('id', $commodityId)
            ->first();
        if (empty($commodity)) {
            throw new LogicException('需要上架的商品不存在');
        }

        $this->commodity = $commodity;
        $this->commodityId = $commodityId;
        $this->warehouseId = $warehouseId;
        $this->count = $count;
        $this->warehouseArea = $warehouseArea;
        // 实例化仓储管理类
        $this->storageManage = new StorageManager();

        // 获取商品储位信息
        $this->commodityStorageInfo = $this->storageManage->getCommodityStorageInfo($this->commodityId, $this->warehouseId);
        // 查看是否符合推荐规则
        $this->canShelvesNewCommodity();
    }

    /**
     * 拿取推荐上架信息
     * @return array
     * @throws LogicException
     */
    public function shelvesStorageInfo()
    {
        // 合并上架建议，进行返回
        return [] + [$this->onePutAway()] + [$this->followPutAway()];
    }

    /**
     * 首次上架
     * 首次上架 推荐一个流通区储位，和 一个密集区储位
     * @return array
     */
    public function onePutAway()
    {
        // 查看是否符合首次上架规则
        if (!$this->isOnePutAway()) {
            return [];
        }
        $returnData = [];
        // 密集区储位肯定推荐，流通区储位是否推荐要查看用户的发货区域是否是流通区
        $returnData[] = $this->storageManage->getNewStorage($this->warehouseId, Warehouse::AREA_STACK);
        if ($this->warehouseArea == Warehouse::AREA_RACK) {
            $returnData[] = $this->storageManage->getNewStorage($this->warehouseId, Warehouse::AREA_RACK);
        }

        // 格式化数据后进行返回
        return $returnData;
    }

    /**
     * 后续上架
     * 非首次上架，拿取之前未存满的储位，展示出来，一直够填满，否则在给出新的储位
     * @return array
     */
    public function followPutAway()
    {
        if ($this->isOnePutAway()) {
            return [];
        }
        // 还剩下需要分配的数量
        $surplusCount = $this->count;
        // 储位最大容量，
        $storageMaxCount = 0;
        // 返回数据
        $returnData = [];

        /** @var WarehousesStorage $container */
        foreach ($this->commodityStorageInfo['storageInfo'] as $container)  {
            // 流通区跳过
            if ($container->storage_area == Warehouse::AREA_RACK) {
                continue;
            }
            // 记录储位最大存放数量
            $storageMaxCount = $container->maxcount;
            // 查看储位是否占满
            $capacityStatus = $container->getCapacityStatus();
            if (!$capacityStatus->isNotFull()) {
                continue;
            }
            // 当前储位可以继续存放商品数量，
            $stashCount= $container->getStashCount();
            if ($surplusCount >= $stashCount) { // 刚好够占完，或者还不够 都先占用
                // 占据一部分
                $returnData[] = $this->handleContainerData($container, $stashCount, true);
                $surplusCount -= $stashCount;
            } else {
                // 现有储位能占完了，占用后 直接跳出循环
                $returnData[] = $this->handleContainerData($container, $surplusCount, true);
                $surplusCount = 0;
                break;
            }
        }

        if ($surplusCount > 0) {
            // 如果现有储位都占据完了， 那么根据储位最大数量，在分配几个储位过来存放，
            // 如果 之前没有记录到密集区储位最大存放数量，那么说明此商品之前没进入过密集区，那么返回一个密集区的储位给用户自由发挥
            if ($storageMaxCount == 0) {
                $tempContainer = $this->storageManage->getNewStorage($this->warehouseId, Warehouse::AREA_STACK);
                $returnData[] = $this->handleContainerData($tempContainer);
                return $returnData;
            }

            // 看下用户还需要几个储位来存放, 需要几个向上取整给操作人员返回回去
            $containerCount = ceil($surplusCount / $storageMaxCount);
            for ($i = 0; $i < $containerCount; $i++) {
                $tempContainer = $this->storageManage->getNewStorage($this->warehouseId, Warehouse::AREA_STACK);
                $returnData[] = $this->handleContainerData($tempContainer);
            }
        }
        return $returnData;
    }

    /**
     * 整理查询出来的储位数据
     * @param WarehousesStorage $container 储位对象
     * @param int $stashCount 可存放数量
     * @param bool $force 是否需要强制存放
     * @return mixed
     */
    public function handleContainerData($container, $stashCount = 0, $force = false)
    {
        // 格式化数据，并且进行一些标记，比如非首次上架查询出来的一些储位是让用户必须进行上架的。
        $returnData = $container->toArray();
        $returnData['force'] = $force;
        // 储位可存放数量,
        if ($this->isOnePutAway()) {
            $returnData['stashCount'] = '未知';
        } else {
            $returnData['stashCount'] = $stashCount;
        }
        return $returnData;
    }


    /**
     * 判断是否是首次上架
     * @return bool true 首次上架， false 后续上架
     */
    public function isOnePutAway()
    {
        if ($this->commodityStorageInfo['status'] == WarehousesStorage::AVAILABLE_STATUS_NOT_OCCUPY) {
            return true;
        }
        return false;
    }

    /**
     * 判断是否可以拿取上架信息
     * @throws LogicException
     */
    public function canShelvesNewCommodity()
    {
        // 如果是未占用的储位，那么判断 $warehouseArea 参数是否传递，如果未传递则进行报错
        if ($this->commodityStorageInfo['status'] == WarehousesStorage::AVAILABLE_STATUS_NOT_OCCUPY && $this->warehouseArea == null) {
            throw new LogicException('新商品上架必须填写发货区域');
        }
    }
}
