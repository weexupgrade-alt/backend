<?php

namespace App\Services\Inventory\StorageManager;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\RecommendWarehouseStorage;
use App\ReturnOrder;
use App\Services\SortedSetTimeService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Illuminate\Support\Facades\Cache;

/**
 * 商品储位推荐管理
 * @property int $commodityId 商品id
 * @property int $warehouseId 仓库id
 * @property int $count 存储数量
 * @property int $sourceType 来源类型
 * @property int $sourceId  来源ID
 */
class ShelvesManager
{
    public int $commodityId;
    public $commodity;
    public int $warehouseId;
    public int $count;
    public $sourceType;
    public $sourceId;

    private StorageManager $storageManage;
    private $commodityStorageInfo;

    /**
     * 在同一个推荐储位的操作中，已经推荐过的储位。
     * @var array
     */
    public static array $exitesStorageIds = [];

    // 来源类型
    public const SOURCE_TYPE_WAREHOUSE_ENTRIES = 'entries';
    public const SOURCE_TYPE_WAREHOUSE_SCATTERED = 'scattered';
    public const SOURCE_TYPE_WAREHOUSE_RETURN = 'return';
    public const SOURCE_TYPE_WAREHOUSE_COMMODITY = 'commodity';
    public const SOURCE_TYPE_BULK_COMMODITY = 'bulk-commodity';

    // 记录一个仓库下的推荐过的储位
    // 有序集合KEY
    public const RECENT_SHELVES_STORAGE_FOR_AREA_AND_WAREHOUSE_ID = 'recent_shelves_storage_for_area_%s_and_warehouse_id_%s';
    // 集合内容过期时间
    public const RECENT_SHELVES_STORAGE_EXPIRE = 300;
    // 新的储位推荐记录到缓存里面，
    // 同一储位 在5分钟之内，应该返回同一种商品。
    //暂时设置过期时间还是300秒 5分钟。
    public const RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID = 'recent_shelves_redis_key_for_commodity_id_%s_and_warehouse_id_%s';

    public function __construct(int $commodityId, int $warehouseId, int $count, $sourceType, $sourceId)
    {
        if ($sourceType != self::SOURCE_TYPE_BULK_COMMODITY) {
            // 查看商品是否存在
            $commodity = Commodity::query()
                ->where('id', $commodityId)
                ->first();
            if (empty($commodity)) {
                throw new LogicException('需要上架的商品不存在');
            }
            $this->commodity = $commodity;
        }

        $this->commodityId = $commodityId;
        $this->warehouseId = $warehouseId;
        $this->count = $count;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        // 实例化仓储管理类
        $this->storageManage = new StorageManager();

        // 获取商品储位信息
        $this->commodityStorageInfo = $this->storageManage->getCommodityStorageInfo($this->commodityId, $this->warehouseId);
    }

    /**
     * 来源类型集合
     * @return string[]
     */
    public static function getSourceTypeList(): array
    {
        return [
            self::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            self::SOURCE_TYPE_WAREHOUSE_SCATTERED,
            self::SOURCE_TYPE_WAREHOUSE_RETURN,
            self::SOURCE_TYPE_WAREHOUSE_COMMODITY,
            self::SOURCE_TYPE_BULK_COMMODITY,
        ];
    }
    /**
     * 获取商品在对应仓库储位的可用空间
     * 有多个密集区则获取密集区中最大可用空间
     * 同时有流通和密集按密集区处理
     * @return null|array
     */
    public function getAvailableWarehouseStorage()
    {
        $warehouseStorage = null;
        if ($this->commodityStorageInfo['status'] == WarehousesStorage::AVAILABLE_STATUS_OCCUPY) {
            $collection = collect($this->commodityStorageInfo['storageInfo']);
            $searchArea = Warehouse::AREA_RACK;
            if ($collection->where('storage_area', Warehouse::AREA_STACK)->count() > 0) {
                //取密集区最大可用空间
                $searchArea = Warehouse::AREA_STACK;
            }
            // 正常情况每个商品只有一个流通区储位
            $warehouseStorage = $collection->where('storage_area', $searchArea)->sortByDesc('can_count')->first();
        }
        return $warehouseStorage;
    }

    /**
     * 拿取推荐上架信息
     * @return array
     * @throws LogicException
     */
    public function shelvesStorageInfo(): array
    {
        $newShelvesStorageList = $this->onePutAway() + $this->followPutAway();
        $isNewStorage = false;
        foreach ($newShelvesStorageList as $sVal) {
            //检查有没推荐新的储位
            if (isset($sVal['isNewStorage']) && $sVal['isNewStorage']) {
                $isNewStorage = true;
                break;
            }
        }
        $cacheKey = vsprintf(self::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
            $this->commodityId,
            $this->warehouseId,
        ]);
        $returnData = $newShelvesStorageList;
        if ($isNewStorage) {
            // 查看本商品，在此仓库内是否有缓存的推荐储位信息
            $redisCacheData = Cache::get($cacheKey);
            //推荐储位总数和缓存是相等的，则直接返回缓存数据
            if ($redisCacheData) {
                $newNeedCount = collect($returnData)->sum("need_count");
                $cacheNeedCount = collect($redisCacheData)->sum("need_count");
                if ($newNeedCount == $cacheNeedCount) {
                    $returnData = $redisCacheData;
                }
            }
        }
        // 查询数据，查看里面，首次上架的储位是否存在已经被占用的情况，如果有，那么还是要重新组织数据
        $storageIds = collect($returnData)->pluck('id')->toArray();
        $storageList = WarehousesStorage::query()->whereIn('id', $storageIds)->get();
        $isRefresh = false;
        foreach ($storageList as $item) {
            // 如果储位被占据，并且占据的不是当前商品，那么重新拿取数据
            if ($item->commodity && $item->commodity_id != $this->commodityId) {
                // 重新拿取数据
                $isRefresh = true;
            }
        }
        if ($isRefresh) {
            $returnData = $this->onePutAway() + $this->followPutAway();
        }

        // 重置缓存和有序集合的到期时间
        Cache::forget($cacheKey);
        Cache::put($cacheKey, $returnData, self::RECENT_SHELVES_STORAGE_EXPIRE);
        foreach ($storageList as $data) {
            // 初始化有序集合工具
            $sortSetTimeService = new SortedSetTimeService(vsprintf(ShelvesManager::RECENT_SHELVES_STORAGE_FOR_AREA_AND_WAREHOUSE_ID, [
                $data->storage_area,
                $data->warehouse_id,
            ]), ShelvesManager::RECENT_SHELVES_STORAGE_EXPIRE);
            // 重置时间
            $sortSetTimeService->addAndDelExpire([$data->id]);
        }
        return $returnData;
    }

    /**
     * 首次上架
     * 首次上架 推荐一个流通区储位，和 一个密集区储位
     * @return array
     */
    public function onePutAway(): array
    {
        // 查看是否符合首次上架规则
        if (!$this->isOnePutAway()) {
            return [];
        }
        $returnData = [
            $this->handleContainerData($this->getNewStorage($this->warehouseId, Warehouse::AREA_RACK)),
            $this->handleContainerData($this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK))
        ];
        // 首次上架需要包括起来给前端返回
        // 密集区储位肯定推荐，流通区储位是否推荐要查看用户的发货区域是否是流通区
//        $initStorageAreas = [
//            Warehouse::AREA_RACK => $this->handleContainerData($this->getNewStorage($this->warehouseId, Warehouse::AREA_RACK)),
//            Warehouse::AREA_STACK => $this->handleContainerData($this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK))
//        ];
//
//        $returnData = $initStorageAreas[Warehouse::AREA_RACK];
//        $returnData['init_storage_areas'] = $initStorageAreas;
        // 格式化数据后进行返回
        return $returnData;
    }

    /**
     * 后续上架
     * 非首次上架，拿取之前未存满的储位，展示出来，一直够填满，否则在给出新的储位
     * @return array
     */
    public function followPutAway(): array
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
        foreach ($this->commodityStorageInfo['storageInfo'] as $container) {
            // 如果已占用多个储位，那么流通区跳过, 否则的话，说明只占用了一个储位，那么不管占用的这个是流通区还是密集区都要考虑存放
            if (count($this->commodityStorageInfo['storageInfo']) > 1) {
                if ($container->storage_area == Warehouse::AREA_RACK) {
                    continue;
                }
            }
            // 记录储位最大存放数量
            $storageMaxCount = $container->maxcount;
            // 查看储位是否占满， 如果已经占满则跳过
            if (!$container->isNotFull()) {
                continue;
            }
            // 当前储位可以继续存放商品数量，
            $stashCount = $container->getStashCount();
            if ($surplusCount > $stashCount) { // 刚好够占完，或者还不够 都先占用
                // 占据一部分
                $returnData[] = $this->handleContainerData($container, $stashCount, $stashCount, true);
                $surplusCount -= $stashCount;
            } else {
                // 现有储位能占完了，占用后 直接跳出循环
                $returnData[] = $this->handleContainerData($container, $surplusCount, $stashCount, true);
                $surplusCount = 0;
                break;
            }
        }

        if ($surplusCount > 0) {
            // 如果现有储位都占据完了， 那么根据储位最大数量，在分配几个储位过来存放，
            // 如果 之前没有记录到密集区储位最大存放数量，那么说明此商品之前没进入过密集区，那么返回一个密集区的储位给用户自由发挥
            if ($storageMaxCount == 0) {
                $tempContainer = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK);
                $returnData[] = $this->handleContainerData($tempContainer);
                return $returnData;
            }

            // 看下用户还需要几个储位来存放, 需要几个向上取整给操作人员返回回去
            $containerCount = ceil($surplusCount / $storageMaxCount);
            for ($i = 0; $i < $containerCount; $i++) {
                // 最多推荐100个储位，感觉推荐的有点多，后续应该要改
                if (count($returnData) >= 100) {
                    break;
                }
                $tempContainer = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK);
                if ($surplusCount >= $storageMaxCount) {
                    $returnData[] = $this->handleContainerData($tempContainer, $storageMaxCount, $storageMaxCount);
                } else {
                    $returnData[] = $this->handleContainerData($tempContainer, $surplusCount, $storageMaxCount);
                }
                $surplusCount -= $storageMaxCount;
            }
        }
        return $returnData;
    }

    /**
     * 拿取一个新的储位，并且记录新储位的id，不重复推荐
     */
    public function getNewStorage($warehouseId, $warehouseArea)
    {
        $newStorage = $this->storageManage->getNewStorage($warehouseId, $warehouseArea, ShelvesManager::$exitesStorageIds);
        // 推荐过的储位，不重复推荐
        $exitesStorageIds = ShelvesManager::$exitesStorageIds;
        $exitesStorageIds[] = $newStorage->id;
        ShelvesManager::$exitesStorageIds = $exitesStorageIds;
        return $newStorage;
    }

    /**
     * 整理查询出来的储位数据
     * @param WarehousesStorage $container 储位对象
     * @param int $stashCount 可存放数量
     * @param bool $force 是否需要强制存放
     * @return array
     */
    public function handleContainerData($container, $needCount = 0, $stashCount = 0, $force = false): array
    {
        // 格式化数据，并且进行一些标记，比如非首次上架查询出来的一些储位是让用户必须进行上架的。
        $returnData = $container->toArray();
        // 记录是否是新储位
        $returnData['isNewStorage'] = empty($returnData['commodity_id']);
        $returnData['force'] = $force;
        $returnData['SKU'] = $this->commodity->SKU;
        $returnData['barCode'] = $this->commodity->barCode;
        $returnData['commodity_id'] = $this->commodity->id;
        $returnData['need_count'] = $needCount;
        // 储位可存放数量,
        if ($this->isOnePutAway()) {
            $returnData['can_count'] = 0;
        } else {
            $returnData['can_count'] = $stashCount;
        }

        if ($returnData['maxcount'] == 0) {
            $returnData['maxcount'] = $stashCount;
        }

        // 将推荐的信息保存下来,强制要求上架的储位不记录，只记录我们推荐的储位
        if (!$force) {
            $this->saveInfo($returnData);
        }
        // 首次上架新增状态显示
        if ($this->isOnePutAway()) {
            $returnData['initialized'] = false;
        } else {
            $returnData['initialized'] = true;
        }
        return $returnData;
    }

    /**
     * 判断是否是首次上架
     * @return bool true 首次上架， false 后续上架
     */
    public function isOnePutAway(): bool
    {
        if ($this->commodityStorageInfo['status'] == WarehousesStorage::AVAILABLE_STATUS_NOT_OCCUPY) {
            return true;
        }
        return false;
    }

    /**
     * 保存推荐信息
     */
    public function saveInfo($data): void
    {
        /** @var AdminUser $user */
        $user = auth('admin')->user();
        $userId = $user->id;
        $model = new RecommendWarehouseStorage();
        $model->source_type = strval($this->sourceType);
        $model->source_id = $this->sourceId;
        $model->warehouse_id = $this->warehouseId;
        $model->commodity_id = $this->commodityId;
        $model->container_id = $data['container_id'];
        $model->warehouses_storages_id = $data['id'];
        $model->storage_area = $data['storage_area'];
        $model->maxcount = $data['maxcount'];
        $model->can_count = $data['can_count'];
        $model->user_id = $userId;
        $model->save();
    }
}
