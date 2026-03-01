<?php

namespace App\Services\Business\Inventory\StorageManager;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageTask;
use App\PutawayWarehouseStorageBatch;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Global\SortedSetTimeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

/**
 * 商品储位推荐管理
 * @property int $commodityId 商品id
 * @property int $warehouseId 仓库id
 * @property int $count 存储数量
 * @property int $sourceType 来源类型
 * @property int $sourceId  来源ID
 * @property int $isTransport  是否转运
 * @property int $sourceUserId  来源数据的用户ID
 */
class ShelvesManager
{
    public int $commodityId;
    public $commodity;
    public int $warehouseId;
    public int $count;
    public $sourceType;
    public $sourceId;
    public $userId;
    public bool $isTransport;
    public int $sourceUserId;

    // 是否超大件的产品需要储位推荐，如果是的话，推荐特定储位
    public bool $isLargeVolume = false;

    /**
     * 获取直接储位推荐数据
     */
    protected $shelvesStorageData = null;

    /**
     * redis 缓存key
     */
    protected $redisCacheKey = '';

    protected StorageManager $storageManage;
    protected $commodityStorageInfo;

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
    //大宗类型
    public const SOURCE_TYPE_BULK_ENTRIES_TRANSPORT = 'bulk_entries_transport';
    public const SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT = 'bulk_entries_non_transport';
    public const SOURCE_TYPE_RETURN_PLAN = 'return_plan';
    public const SOURCE_TYPE_RETURN_PLAN_ERROR = 'return_plan_error';

    // 记录一个仓库下的推荐过的储位
    // 有序集合KEY
    public const RECENT_SHELVES_STORAGE_FOR_AREA_AND_WAREHOUSE_ID = Helper::REDIS_KEY_PREFIX . 'recent_shelves_storage_for_area_%s_and_warehouse_id_%s';
    // 集合内容过期时间
    public const RECENT_SHELVES_STORAGE_EXPIRE = 300;
    // 新的储位推荐记录到缓存里面，
    // 同一储位 在5分钟之内，应该返回同一种商品。
    //暂时设置过期时间还是300秒 5分钟。
    public const RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID = Helper::REDIS_KEY_PREFIX . 'recent_shelves_redis_key_for_commodity_id_%s_and_warehouse_id_%s';

    public function __construct(
        string $dataType,
        int $commodityId,
        int $warehouseId,
        int $count,
        $sourceType,
        $sourceId,
        $isTransport = false,
        $isLargeVolume = false,
    ) {
        if ($sourceType != self::SOURCE_TYPE_BULK_COMMODITY) {
            // 查看商品是否存在
            $commodity = Commodity::query()
                ->where('id', $commodityId)
                ->first();
            if (empty($commodity)) {
                throw new LogicException(Helper::trans('shelves-manager.construct.commodity-not-exist'));
            }
            $this->commodity = $commodity;
        }

        $this->commodityId = $commodityId;
        $this->warehouseId = $warehouseId;
        $this->count = $count;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->isLargeVolume = $isLargeVolume;
        /** @var AdminUser $adminUser */
        $adminUser = auth('admin')->user();
        $this->userId = $adminUser->id;
        if (empty($this->userId)) {
            throw new LogicException(Helper::trans('shelves-manager.construct.user-not-found'));
        }
        $this->isTransport = $isTransport;
        // 实例化仓储管理类
        $this->storageManage = new StorageManager();

        // 创建redis缓存key
        $this->redisCacheKey = vsprintf(self::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
            $this->commodityId,
            $this->warehouseId,
        ]);

        // 获取商品储位信息
        $this->commodityStorageInfo = $this->storageManage->getCommodityStorageInfo(
            $this->commodityId,
            $this->warehouseId
        );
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
            //大宗
            self::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            self::SOURCE_TYPE_RETURN_PLAN,
            self::SOURCE_TYPE_RETURN_PLAN_ERROR,
        ];
    }

    /**
     * 获取商品在对应仓库储位的可用空间
     * 有多个密集区则获取密集区中最大可用空间
     * 同时有流通和密集按密集区处理
     * @return null|Collection
     */
    public function getAvailableWarehouseStorage()
    {
        $warehouseStorage = null;
        if ($this->commodityStorageInfo['status'] == WarehouseStorage::AVAILABLE_STATUS_OCCUPY) {
            $collection = collect($this->commodityStorageInfo['storageInfo']);
            // 正常情况每个商品只有一个流通区储位
            $searchArea = Warehouse::AREA_RACK;
            if ($collection->where('storage_area', Warehouse::AREA_STACK)->count() > 0) {
                //取密集区最大可用空间
                $searchArea = Warehouse::AREA_STACK;
            }
            // 若有多个密集区，全部返回并按可上架数量排序
            $warehouseStorage = $collection->where('storage_area', $searchArea)
                ->where('can_count', '>', 0)
                ->sortByDesc('can_count');
        }
        return $warehouseStorage;
    }

    /**
     * 直接获取储位推荐数据
     */
    private function getShelvesStorageData()
    {
        if (empty($this->shelvesStorageData)) {
            $this->shelvesStorageData = $this->onePutAway() + $this->followPutAway();
        }
        return $this->shelvesStorageData;
    }

    /**
     * 是否需要获取新的数据
     * 判断逻辑：
     * 1. 如果存在新的储位。则判断本次直接推荐的储位和缓存内的储位需求产品数是否相同，如果不同，这使用直接推荐的储位
     * 2. 如果缓存内的数据发生了已经被占用的情况，那么也要重新推荐储位
     * @return bool
     */
    private function isGetNewData()
    {
        $newShelvesStorageList = $this->getShelvesStorageData();
        $isNewStorage = false;
        foreach ($newShelvesStorageList as $sVal) {
            //检查有没推荐新的储位
            if (isset($sVal['isNewStorage']) && $sVal['isNewStorage']) {
                $isNewStorage = true;
                break;
            }
        }
        if ($isNewStorage) {
            // 拿取缓存，能走到这一步必然是有缓存数据的
            list($redisCacheData,) = json_decode(Redis::get($this->redisCacheKey), true);

            // 查询数据，查看里面，首次上架的储位是否存在已经被占用的情况，如果有，那么还是要重新组织数据
            $storageIds = collect($redisCacheData)->pluck('id')->toArray();
            /** @var WarehouseStorage[] $storageList */
            $storageList = WarehouseStorage::query()->whereIn('id', $storageIds)->get();
            foreach ($storageList as $item) {
                // 如果储位被占据，并且占据的不是当前商品，那么重新拿取数据
                if ($item->commodity_id && $item->commodity_id != $this->commodityId) {
                    // 重新整理数据
                    return true;
                }
            }

            //推荐储位总数和缓存是不同的，那么也要重新整理数据
            $newNeedCount = collect($newShelvesStorageList)->sum("need_count");
            $cacheNeedCount = collect($redisCacheData)->sum("need_count");
            if ($newNeedCount == $cacheNeedCount) {
                // 使用缓存数据
                return false;
            }
        }
        return true;
    }

    /**
     * 加工处理redis缓存数据，重置更新或直接返回缓存数据
     */
    public function handleRedisCacheData()
    {
        // 标记是否是新缓存，或者重置了缓存，应该这两种情况要刷新序列化里面的过期时间
        $isNewOrRefreshCache = false;
        // 直接推荐的储位
        $newShelvesStorageList = $this->getShelvesStorageData();
        // 缓存内的推荐储位数据的剩余时间
        $ttl = Redis::ttl($this->redisCacheKey);
        // 根据缓存是否存在，决定两条线路的数据处理
        // 如果缓存不存在，那么就是第一次进来， 记录缓存，记录请求管理员id， 记录序列化过期时间
        // 如果是后续进来，已经存在缓存，那么还是要查看下，是否满足重置时间的需求
        if ($ttl > 0) {
            list($redisCacheStorageList, $cacheUserList) = json_decode(Redis::get($this->redisCacheKey), true);
            $isGetNewData = $this->isGetNewData();
            $returnData = $isGetNewData ? $newShelvesStorageList : $redisCacheStorageList;
            // 如果缓存存在，那么查看是否需要重置缓存，
            // 1. 如果本次请求是新的管理员请求，那么需要重置时间
            // 2. 如果是之前数据已经不正确了，需要重新拿取数据，那么也需要重置一下缓存
            if (!in_array($this->userId, $cacheUserList) || $isGetNewData) {
                // 这种情况需要重置缓存时间，其他情况不用
                $isNewOrRefreshCache = true;
                Redis::del($this->redisCacheKey);
                Redis::setex(
                    $this->redisCacheKey,
                    self::RECENT_SHELVES_STORAGE_EXPIRE,
                    json_encode([
                        $returnData,
                        collect($cacheUserList)->push($this->userId)->unique()->toArray()
                    ])
                );
            }
        } else {
            // 如果缓存不存在，则直接使用新推荐的数据
            $returnData = $newShelvesStorageList;
            // 如果缓存不存在，记录缓存
            Redis::setex(
                $this->redisCacheKey,
                self::RECENT_SHELVES_STORAGE_EXPIRE,
                json_encode([
                    $returnData, [$this->userId]
                ])
            );
            $isNewOrRefreshCache = true;
        }

        // 处理序列化时间相关事宜
        if ($isNewOrRefreshCache) {
            $storageIds = collect($returnData)->pluck('id')->toArray();
            /** @var WarehouseStorage[] $storageList */
            $storageList = WarehouseStorage::query()->whereIn('id', $storageIds)->get();
            foreach ($storageList as $data) {
                // 初始化有序集合工具
                $sortSetTimeService = new SortedSetTimeService(vsprintf(ShelvesManager::RECENT_SHELVES_STORAGE_FOR_AREA_AND_WAREHOUSE_ID, [
                    $data->storage_area,
                    $data->warehouse_id,
                ]), ShelvesManager::RECENT_SHELVES_STORAGE_EXPIRE);
                // 重置或写入插入时间
                $sortSetTimeService->addAndDelExpire([$data->id]);
            }
        }

        // 缓存可能刚创建，或者重置了，或者可能没有重置缓存，此处重新获取缓存过期时间进行返回
        $ttl = Redis::ttl($this->redisCacheKey);
        return [$returnData, $ttl];
    }

    /**
     * 拿取推荐上架信息
     * @return array
     * @throws LogicException
     */
    public function shelvesStorageInfo(): array
    {
        list($returnData, $ttl) = $this->handleRedisCacheData();

        // 记录每个储位缓存的剩余时间
        foreach ($returnData as $key => $returnDatum) {
            // 只有新的储位才会有缓存机制
            if (isset($returnDatum['isNewStorage']) && $returnDatum['isNewStorage']) {
                // 缓存结束时间 减去 当前时间 就是剩余的时间
                $returnData[$key]['cacheStorageTime'] = $ttl;
            } else {
                // 已存在储位缓存时间是0
                $returnData[$key]['cacheStorageTime'] = 0;
            }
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

        // 用户配置了密集区独占，或者发货区域是密集区，那么只推荐密集区储位
        if (
            $this->commodity &&
            (WarehouseStorage::canOnlyPutAwayToStackContainer($this->commodity->user_id, $this->warehouseId) ||
                Commodity::getOutboundAreaStatic($this->commodity->id, $this->warehouseId) == Warehouse::AREA_STACK)
        ) {
            return [
                $this->handleContainerData($this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK, []))
            ];
        } else {
            $return = [];
            //转运只推荐密集区和卡板区储位, 如果是超大储位的话，也是只推荐一个密集区储位
            if (!$this->isTransport && !$this->isLargeVolume) {
                $newAreaRack = $this->getNewStorage($this->warehouseId, Warehouse::AREA_RACK, [], false);
                if ($newAreaRack) {
                    $return[] = $this->handleContainerData($newAreaRack);
                }
            }
            $newAreaStack = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK, []);
            if ($newAreaStack) {
                $return[] = $this->handleContainerData($newAreaStack);
            }
            return $return;
        }
    }

    /**
     * 后续上架
     * 非首次上架，拿取之前未存满的储位，展示出来，一直够填满，否则在给出新的储位
     * 在给出新的储位的时候，要根据之前储位的楼层，来推荐同一楼层的储位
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
        // 需要拿取的储位层级
        $layer = null;

        // 在这里整理一下已占有储位的信息，拿取到最近一次上架的储位信息。
        $allStorageInfo = collect($this->commodityStorageInfo['storageInfo']);

        if ($this->isLargeVolume) {
            // 大储位上架：只保留 container_id >= 1000000 的储位
            $storageInfo = $allStorageInfo->filter(function ($item) {
                return intval($item->container_id) >= 1000000;
            });
        } else {
            // 小储位上架：只保留 container_id < 1000000 的储位
            $storageInfo = $allStorageInfo->filter(function ($item) {
                return intval($item->container_id) < 1000000;
            });
        }

        // 首先拿取现有储位id
        $nowContainerId = $storageInfo->pluck('container_id')->unique()->toArray();
        // 找到最近上架的储位
        $warehouseStorageBoxCommodity = WarehouseStorageBoxCommodity::query()
            ->whereIn('container_id', $nowContainerId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('mounted_count', '>', 0)
            ->orderByDesc('created_at')
            ->first();
        if (!empty($warehouseStorageBoxCommodity)) {
            // 如果没有找到最近上架的储位，那么默认不走层级来拿取储位
            $earliestContainerId = $warehouseStorageBoxCommodity->container_id;
            $layer = $storageInfo->where('container_id', $earliestContainerId)->first()->layer;
        }

        /** @var WarehouseStorage $container */
        foreach ($storageInfo as $container) {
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
            // 机器人上架产品只上架已有储位的货物，所以只在后续上架中判断锁定
            if ($container->isLocked()) {
                // 查看机器人是否锁定了该储位，若已被机器人锁定，则抛出异常
                /** @var AdminUser|null $user */
                $user = \Auth::user();
                // @codingStandardsIgnoreStart
                $message = "产品SKU：{$this->commodity->SKU}" . PHP_EOL .
                    "储位:{$container->storage_area}-{$container->container_id}" . PHP_EOL .
                    "请求来源:{$this->sourceType}" . PHP_EOL .
                    "管理员:" . (is_null($user) ? 'Console' : $user->id . "({$user->name})") . PHP_EOL .
                    "推荐时已被机器人锁定，提醒管理员稍后再试";
                // @codingStandardsIgnoreEnd
                Helper::writeLog('robot_putaway_job', $message);
                NotifyServer::sendInfo($message, [Feishu::TAG_ROBOT], Feishu::LEVEL_INFO);
                throw new LogicException(Helper::trans('shelves-manager.shelves-storage-info.storage-locked'));
            }
            if (!$this->isTransport) {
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
            } else {
                //转运推荐要返回所有未满的储位
                $returnData[] = $this->handleContainerData($container, $this->count, $this->count, true);
                $surplusCount = 0;
            }
        }

        if ($surplusCount > 0) {
            // 如果现有储位都占据完了， 那么根据储位最大数量，在分配几个储位过来存放，
            // 如果 之前没有记录到密集区储位最大存放数量，那么说明此商品之前没进入过密集区，那么返回一个密集区的储位给用户自由发挥
            if ($storageMaxCount == 0) {
                $tempContainer = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK, [], true, $layer);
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
                $tempContainer = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK, [], true, $layer);
                if ($surplusCount >= $storageMaxCount) {
                    $returnData[] = $this->handleContainerData($tempContainer, $storageMaxCount, $storageMaxCount);
                } else {
                    $returnData[] = $this->handleContainerData($tempContainer, $surplusCount, $storageMaxCount);
                }
                $surplusCount -= $storageMaxCount;
            }
        } elseif ($this->isTransport) {
            //转运推荐每次推荐都返回一个新储位
            $tempContainer = $this->getNewStorage($this->warehouseId, Warehouse::AREA_STACK, [], true, $layer);
            $returnData[] = $this->handleContainerData($tempContainer);
            return $returnData;
        }
        return $returnData;
    }

    /**
     * 拿取一个新的储位，并且记录新储位的id，不重复推荐
     */
    public function getNewStorage(
        $warehouseId,
        $warehouseArea,
        $withoutGlobalScopes = [],
        $containerIsNullException = true,
        $layer = null
    ) {
        if (!$this->isTransport) {
            /** @var Commodity|null $commodity */
            $commodity = Commodity::query()->find($this->commodityId);
            if (empty($commodity)) { //大转小，这里还拿不到 $commodity , 所以从任务中取用户
                /** @var WarehouseStorageTask $task */
                $task = WarehouseStorageTask::query()->find($this->sourceId);
                $userId = $task->user_id;
            } else {
                $userId = $commodity->user_id;
            }
        } else {
            $userId = $this->sourceUserId;
        }
        /** @var Builder|Model|object|null $newStorage */
        $newStorage = $this->storageManage->getNewStorage(
            $warehouseId,
            $warehouseArea,
            ShelvesManager::$exitesStorageIds,
            $userId,
            $withoutGlobalScopes,
            $containerIsNullException,
            $layer,
            $this->isLargeVolume
        );
        if (!is_null($newStorage)) {
            // 推荐过的储位，不重复推荐
            $exitesStorageIds = ShelvesManager::$exitesStorageIds;
            $exitesStorageIds[] = $newStorage->id;
            ShelvesManager::$exitesStorageIds = $exitesStorageIds;
        }
        return $newStorage;
    }

    /**
     * 整理查询出来的储位数据
     * @param WarehouseStorage $container 储位对象
     * @param int $stashCount 可存放数量
     * @param bool $force 是否需要强制存放
     * @return array
     */
    public function handleContainerData($container, $needCount = 0, $stashCount = 0, $force = false): array
    {
        // 格式化数据，并且进行一些标记，比如非首次上架查询出来的一些储位是让用户必须进行上架的。
        $returnData = $container->toArray();
        // 记录是否是新储位
        $returnData['isNewStorage'] = is_null($returnData['commodity_id']);
        $returnData['force'] = $force;
        $returnData['SKU'] = $this->commodity ? $this->commodity->SKU : '';
        $returnData['barCode'] = $this->commodity ? $this->commodity->barCode : '';
        $returnData['commodity_id'] = $this->commodity ? $this->commodity->id : 0;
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

        // 如果推荐的储位是新储位且is_full=true时，则把is_full=false返回
        if ($returnData['isNewStorage'] && boolval($returnData['is_full']) === true) {
            $returnData['is_full'] = false;
        }
        return $returnData;
    }

    /**
     * 判断是否是首次上架
     * @return bool true 首次上架， false 后续上架
     */
    public function isOnePutAway(): bool
    {
        if ($this->commodityStorageInfo['status'] == WarehouseStorage::AVAILABLE_STATUS_NOT_OCCUPY) {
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
        $model = new WarehouseStocktakeRecommendStorageLog();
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
