<?php

namespace App\Services\Business\Inventory\StorageManager;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\InboundOrderWarehouseStorageBoxMap;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Services\Global\SortedSetTimeService;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class StorageManager
{
    public const PUT_AWAY_LOCK = "LOCK_COMMODITY_PUT_AWAY_WAREHOUSE_ID_%s_STORAGE_NUMBER_%s_STORAGE_AREA_%s";

    public const SOURCE_TYPE_PUTAWAY = 'PUTAWAY'; // 人工上架
    public const SOURCE_TYPE_ROBOT_PUTAWAY = 'ROBOT_PUTAWAY'; // 机器人上架
    public const SOURCE_TYPE_SCATTER_PUTAWAY = 'SCATTER_PUTAWAY'; // 零星上架
    public const SOURCE_TYPE_TO_COMMODITY = 'TO_COMMODITY'; // 大转小
    public const SOURCE_TYPE_TO_BULK_COMMODITY = 'TO_BULK_COMMODITY'; // 小转大
    public const SOURCE_TYPE_RETURN_PLAN = 'RETURN_PLAN'; // 退件

    public const SOURCE_TYPE_RETURN_PLAN_ENTRIES = 'RETURN_PLAN_ENTRIES'; // 退仓
    public const CHANGE_METHOD_RETURN_PLAN_ERROR = 'RETURN_PLAN_ERROR'; // 退仓 异常货物


    public function __construct($dataType = 'commodity')
    {
    }

    /**
     * 获取储位上架锁来源类型
     */
    public static function getSourceType()
    {
        return [
            self::SOURCE_TYPE_PUTAWAY,
            self::SOURCE_TYPE_ROBOT_PUTAWAY,
            self::SOURCE_TYPE_SCATTER_PUTAWAY,
            self::SOURCE_TYPE_TO_COMMODITY,
            self::SOURCE_TYPE_TO_BULK_COMMODITY,
            self::SOURCE_TYPE_RETURN_PLAN,
        ];
    }

    // 关于上架的参数验证
    public static function validateShelvesArray()
    {
        return [
            // commodity_id 为 需要上架的产品id
            'shelves_data' => [
                'required',
                'array',
                'bail',
            ],
            'shelves_data.*.commodity_id' => [
                'required',
            ],
            // 头程上架上架的产品数量
            'shelves_data.*.count' => [
                'required',
                'integer',
                'min:1',
                'max:100000',
            ],
            // 头程上架上架存放的储位区域，分为密集区(AREA_STACK)，流通区(Warehouse::AREA_RACK)
            'shelves_data.*.storage_area' => [
                'required',
            ],
            // 储位最大容纳数量
            'shelves_data.*.maxcount' => [
                'required',
                'integer',
                'min:1',
                'max:100000',
            ],
            // 需要上架的储位编号
            'shelves_data.*.container_id' => [
                'required'
            ],
        ];
    }

    public static function validateTransportShelvesArray(): array
    {
        return [
            // 需要上架的箱子id
            'shelves_data.*.box_id' => [
                'required',
            ],
            // 需要上架的储位编号
            'shelves_data.*.container_id' => [
                'required',
            ],
            // 头程上架上架存放的储位区域，分为密集区(AREA_STACK)，流通区(Warehouse::AREA_RACK)
            'shelves_data.*.storage_area' => [
                'required',
            ],
            // 此参数表示 储位是否放满
            'shelves_data.*.is_full' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
        ];
    }

    public static function validateShelvesErrorMessageArray()
    {
        return [
            'shelves_data.*.commodity_id.required' => Helper::trans('storage-manager.validate-shelves-error-message-array.commodity-id-required'),
            'shelves_data.*.count.required' => Helper::trans('storage-manager.validate-shelves-error-message-array.count-required'),
            'shelves_data.*.count.numeric' => Helper::trans('storage-manager.validate-shelves-error-message-array.count-numeric'),
            'shelves_data.*.count.min' => Helper::trans('storage-manager.validate-shelves-error-message-array.count-min'),
            'shelves_data.*.count.max' => Helper::trans('storage-manager.validate-shelves-error-message-array.count-max'),
            'shelves_data.*.storage_area.required' => Helper::trans('storage-manager.validate-shelves-error-message-array.storage-area-required'),
            'shelves_data.*.maxcount.required' => Helper::trans('storage-manager.validate-shelves-error-message-array.maxcount-required'),
            'shelves_data.*.maxcount.numeric' => Helper::trans('storage-manager.validate-shelves-error-message-array.maxcount-numeric'),
            'shelves_data.*.maxcount.min' => Helper::trans('storage-manager.validate-shelves-error-message-array.maxcount-min'),
            'shelves_data.*.maxcount.max' => Helper::trans('storage-manager.validate-shelves-error-message-array.maxcount-max'),
            'shelves_data.*.container_id.required' => Helper::trans('storage-manager.validate-shelves-error-message-array.container-id-required'),
            'shelves.data.required' => Helper::trans('admin-warehouse-entries.do-put-away.data-error'),
            'shelves.data.array' => Helper::trans('admin-warehouse-entries.do-put-away.data-error'),
            //'shelves_data.*.box_id.required' => '转运上架箱子数据必须填写',
        ];
    }

    /**
     * 临时控制逻辑，大宗产品上架的时候，不可以上架到流通区
     */
    public static function tempBulkEntriesPutAwayNotRack($shelvesData)
    {
        $rackArea = collect($shelvesData)->filter(function ($data) {
            return $data['storage_area'] == Warehouse::AREA_RACK;
        })->first();

        if ($rackArea) {
            throw new LogicException(Helper::trans('storage-manager.temp-bulk-entries-put-away-not-rack.bulk-not-allow-rack'));
        }
    }

    /**
     * 有清点单的上架，这里需要一个验证，验证上架的商品数量，和清点的商品数量要一致
     * 不一致要报错
     */
    public static function validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData, $isTransport = false, $isTruck = false, $arrivedTruckCount = 0)
    {
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = InboundOrderStocktake::query()->with('items')->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.stock-take-not-exist'));
        }
//        if ($stockTake->status != InboundOrderStocktake::STATUS_WAIT_PUT) {
//            throw new LogicException('该清点记录不是等待上架状态');
//        }

        // 实到卡板数校验
        if ($isTruck && !$isTransport && !$arrivedTruckCount) {
            throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.arrived-truck-count-required'));
        } elseif (!$isTruck && intval($arrivedTruckCount) > 0) {
            throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.non-truck-batch-cannot-fill-truck-count'));
        }

        if (!$isTransport) {
            $commodityIdShelvesList = collect($shelvesData)->pluck('commodity_id')->toArray();
            /** @psalm-suppress InaccessibleProperty */
            foreach ($stockTake->items as $item) {
                //清点数量为0的跳过 以及 剩余上架数量为0的也跳过
                if ($item->count <= 0) {
                    continue;
                }
                if (!in_array($item->commodity_id, $commodityIdShelvesList)) {
                    throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.commodity-not-shelved'));
                }
                foreach ($shelvesData as $datum) {
                    $stocktakeItemId = $datum['stocktake_item_id'] ?? null;
                    if ($stocktakeItemId) {
                        if ($stocktakeItemId == $item->id) {
                            if ($datum['commodity_id'] == $item->commodity_id) {
                                $commodityShelvesCount = collect($shelvesData)->filter(function ($row) use ($item) {
                                    return $row['commodity_id'] == $item->commodity_id;
                                })->sum('count');
                                if ($commodityShelvesCount != intval($item->count - $item->put_item_count)) {
                                    $commodity = $item->commodity;
                                    throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.stock-take-shelves-count-mismatch', ['barCode' => $commodity->barCode]));
                                }
                            }
                        }
                    }
                }
            }
        } else {
            // 关于转运的清点要加一些验证
            // 1. 本次上架的box_id 应该是和清点详情内的箱子id 一一对应的，不能多，不能少
            // 2. 判断清点状态，转运的不可以重复上架
            // 3. 已经上架过得箱子，不可以重复上架
            // 开始判断 1
            $stockTakeBoxes = $stockTake->boxes;
            // 拿取上架数据的箱子id
            $shelvesBoxList = implode(',', collect($shelvesData)->pluck('box_id')->toArray());
            // 将所有上架箱子整理一下
            $shelvesBoxList = explode(',', $shelvesBoxList);

            if ($stockTakeBoxes->count() != count($shelvesBoxList)) {
                throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.box-count-mismatch'));
            }

            $stockTakeBoxes->each(function ($item) use ($shelvesBoxList) {
                // 查看清点的箱子 和 准备上架的箱子是否一一对应
                if (!in_array($item->box_id, $shelvesBoxList)) {
                    throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.box-not-shelved', ['boxId' => $item->box_id]));
                }
            });

            // 开始判断2
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            if ($stockTake->state == InboundOrderStocktake::STATUS_FINISHED) {
                throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.stock-take-completed'));
            }

            // 开始判断3
            InboundOrderBox::query()
                ->whereIn('id', $shelvesBoxList)
                ->each(function ($box) {
                    if ($box->state == InboundOrderBox::STATE_CHECKED) {
                        throw new LogicException(Helper::trans('storage-manager.validate-stock-take-and-put-away-data-agree.box-already-shelved', ['boxId' => $box->id]));
                    }
                });
        }
    }


    /**
     * 以下几个函数保证执行上架操作的时候同一个储位不能并发修改，防止意外产生
     */
    /**
     * 当前准备上架的储位是否被锁
     * @param array $storageNumberList
     * @param int $warehouseId
     * @throws LogicException
     */
    public function batchStorageIsLock(array $storageNumberList, int $warehouseId)
    {
        foreach ($storageNumberList as $lockData) {
            foreach ($lockData as $containerId => $storageArea) {
                if (empty($containerId)) {
                    // @codingStandardsIgnoreLine
                    Helper::writeLog('put-away-lock-error', '准备锁定头程，但是储位id为空:' . json_encode($storageNumberList));
                    continue;
                }
                $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $containerId, $storageArea);
                $lock = Cache::get($lockStr);
                if ($lock) {
                    throw new LogicException(Helper::trans('storage-manager.batch-storage-is-lock.storage-locked', ['containerId' => $containerId]));
                }
            }
        }
    }

    /**
     * 获取本次上架的储位和储位区域信息
     * @param $shelvesData
     * @return array
     */
    public function getPutAwayContainerAndArea($shelvesData): array
    {
        return collect($shelvesData)
            ->map(fn($item) => [$item['container_id'] => $item['storage_area']])
            ->toArray();
    }

    /**
     * 排他锁(包含批量锁定)
     * 人工上架、机器人上架、零星上架、大转小、退件几个操作互斥
     */
    public function exclusiveBatchStorageLock(string $sourceType, int $orderId, string $orderType, int $adminId, int $warehouseId, array $shelvesData, bool $isTransport = false): void
    {
        foreach ($shelvesData as $data) {
            $containerId = $data['container_id'];
            $storageArea = $data['storage_area'];
            $commodityId = $data['commodity_id'] ?? null;
            $count = $data['count'] ?? 0;
            $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $containerId, $storageArea);
            Cache::put($lockStr, 1, 300);
            WarehouseStoragePutawayHoldLog::holdExclusiveLock([
                'source_type' => $sourceType,
                'orderable_id' => $orderId,
                'orderable_type' => $orderType,
                'admin_id' => $adminId,
                'warehouse_id' => $warehouseId,
                'container_id' => $containerId,
                'storage_area' => $storageArea,
                'commodity_id' => $commodityId,
                'count' => $count,
                'isTransport' => $isTransport,
            ]);
        }
    }

    /**
     * 移除储位锁(包含排他锁)
     */
    public function batchStorageDeleteLock(array $storageNumberList, int $warehouseId, string $sourceType): void
    {
        foreach ($storageNumberList as $lockData) {
            foreach ($lockData as $containerId => $storageArea) {
                $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $containerId, $storageArea);
                Cache::forget($lockStr);
                WarehouseStoragePutawayHoldLog::releaseExclusiveLock(
                    $warehouseId,
                    $containerId,
                    $storageArea,
                    $sourceType
                );
            }
        }
    }

    /**
     * 根据商品id获取对应储位信息
     * @param int $commodityId 商品id
     * @param int $warehouseId 仓库id
     * @return array 返回的信息格式要包含： 是否占用的有储位， 每个占用储位的具体信息
     * @throws LogicException
     */
    public function getCommodityStorageInfo(int $commodityId, int $warehouseId): array
    {
        $returnData = [
            'status' => WarehouseStorage::AVAILABLE_STATUS_NOT_OCCUPY, // 默认未占据
            'storageInfo' => [], // 储位具体信息
            'count' => 0,  // 总占据的数量
        ];
        // 根据商品id 去查询储位
        $warehouseStorage = WarehouseStorage::query()
            ->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->whereIn('allow_type', ['all', 'putaway'])
            ->get();
        foreach ($warehouseStorage as $storage) {
            $returnData['storageInfo'][] = $storage;
            $returnData['count'] += $storage->total_mounted_count; // 记录每个储位的所有批次现在已占用的数量
        }
        $warehouseStorageCount = WarehouseStorage::query()
            ->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)->count();
        if ($warehouseStorageCount > 0) {
            $returnData['status'] = WarehouseStorage::AVAILABLE_STATUS_OCCUPY;
        }

        // 对于储位具体信息进行一个排序, 方便去拿的时候，从前到后拿到正序排序的储位。
        $collection = collect($returnData['storageInfo']);
        $returnData['storageInfo'] = $collection->sortBy('id')->values()->all();
        return $returnData;
    }

    /**
     * 根据头程ID获取对应转运储位信息
     * @param int $entryId
     * @param int $warehouseId
     * @return array
     */
    public function getTransportStorageInfo(int $entryId, int $warehouseId): array
    {
        $returnData = [
            'status' => WarehouseStorage::AVAILABLE_STATUS_NOT_OCCUPY, // 默认未占据
            'storageInfo' => [], // 储位具体信息
            'count' => 0,  // 总占据的数量
        ];

        //找到头程的所有箱子和头程箱子
        $entry = InboundOrder::query()->where('id', $entryId)->first();
        $entryBoxIds = $entry->boxes()->select('id');
        //找到头程箱子对应的储位箱子
        $storageBoxIds = InboundOrderWarehouseStorageBoxMap::query()->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds)
            ->select('bulk_storage_box_id');
        //找到储位箱子对应的储位有哪些未满
        $maxLimit = 20;//最多20个储位
        $warehouseStorageModel = WarehouseStorage::query()
            ->whereHas('storageBoxes', function (Builder $query) use ($storageBoxIds) {
                return $query->whereIn('id', $storageBoxIds);
            })
            ->where('warehouse_id', $warehouseId)
            ->where('is_transport', true)
            ->limit($maxLimit);
        $warehouseStorageNoTypeModel = clone $warehouseStorageModel;
        $warehouseStorage = $warehouseStorageModel->whereIn('allow_type', ['all', 'putaway'])->where('is_full', false)->get();
        $warehouseStorageCount = $warehouseStorageNoTypeModel->count();
        if ($warehouseStorageCount > 0) {
            $returnData['status'] = WarehouseStorage::AVAILABLE_STATUS_OCCUPY;
        }
        foreach ($warehouseStorage as $storage) {
            $returnData['storageInfo'][] = $storage;
            $returnData['count'] += $storage->total_mounted_count; // 记录每个储位的所有批次现在已占用的数量
        }

        // 对于储位具体信息进行一个排序, 方便去拿的时候，从前到后拿到正序排序的储位。
        $collection = collect($returnData['storageInfo']);
        $returnData['storageInfo'] = $collection->sortBy('id')->values()->all();
        return $returnData;
    }

    /**
     * 根据储位id获取对应储位信息
     * @param int $containerId
     * @param int $warehouseId
     */
    public function getStorageInfo(int $containerId, string $storageArea, int $warehouseId)
    {
        return WarehouseStorage::query()
            ->where('container_id', $containerId)
            ->where('storage_area', $storageArea)
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    /**
     * 获取一个未占用的新的储位
     * @param int $warehouseId
     * @param string $warehouseArea
     * @param array $excludeIds 此数组中的id 去除不用
     * @param int $userId
     * @param array $withoutGlobalScopes 取消部分全局作用域
     * @param bool $containerIsNullException 储位数据为空时是否抛异常，否则返回NULL
     * @param null|integer $layer 去对应的层拿取储位
     * @return Builder|Model|object
     * @throws LogicException
     */
    public function getNewStorage(
        int $warehouseId,
        string $warehouseArea,
        array $excludeIds,
        $userId,
        array $withoutGlobalScopes = [],
        bool $containerIsNullException = true,
        $layer = null,
        $isLargeVolume = false
    ) {
        // 近期推荐过的储位不在进行重复推荐，
        $sortSetTimeService = new SortedSetTimeService(vsprintf(ShelvesManager::RECENT_SHELVES_STORAGE_FOR_AREA_AND_WAREHOUSE_ID, [
            $warehouseArea,
            $warehouseId,
        ]), ShelvesManager::RECENT_SHELVES_STORAGE_EXPIRE);
        $notIds = $sortSetTimeService->getAndDelExpire();

        // 合并本次已经推荐过的储位，和近期推荐过的储位
        $excludeIds = array_merge($excludeIds, $notIds);

        // 按正序排列，查找出来一个未占用的储位
        $query = WarehouseStorage::query();
        if ($withoutGlobalScopes) {
            $query->withoutGlobalScopes($withoutGlobalScopes);
        }
        $query->whereNull('commodity_id')
            ->whereNull('user_id')
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $warehouseArea)
            ->whereNotIn('id', $excludeIds)
            ->whereIn('allow_type', ['all', 'putaway']);
        // 如果指定了储位的层级，那么就去对应的层级去拿取数据
        $query->when($layer, function ($query) use ($layer) {
            return $query->where('layer', $layer);
        });
        // 如果需要超大储位的时候，从100w以上储位拿取
        if ($isLargeVolume) {
            $query->whereRaw('container_id::int >= 1000000');
        } else {
            $query->whereRaw('container_id::int < 1000000');
        }
        if ($warehouseArea == Warehouse::AREA_STACK) {
            $query = $this->setStackContainerArea($userId, $warehouseId, $query, $isLargeVolume);
        }
        $container = $query
            ->orderByRaw("CAST(container_id AS BIGINT) ASC")
            ->first();
        if (is_null($container)) {
            // 如果储位不存在，由于加入了层级的概念，如果当前层级没有数据，那么就按照默认的推荐规则来获取
            if ($layer !== null) {
                $container = $this->getNewStorage(
                    $warehouseId,
                    $warehouseArea,
                    $excludeIds,
                    $userId,
                    $withoutGlobalScopes,
                    $containerIsNullException,
                    null,
                    $isLargeVolume
                );
            }
            if (is_null($container)) {
                if ($containerIsNullException) {
                    throw new LogicException(Helper::trans('storage-manager.get-new-storage.no-available-storage'));
                }
            }
        }
        return $container;
    }

    /**
     * @param Builder $query
     * 如果是要分配密集区储位，那么需要根据 config/stock_storage.php 里的配置
     * 如果用户有配置了密集区储位，那么从这个区域读取
     * 如果用户没有配置密集区储位，那么则从未被指定给特定用户的储位中读取
     */
    private function setStackContainerArea(int $userId, int $warehouseId, Builder $query, $isLargeVolume)
    {
        $allUserConfig = config('stack_storage');
        if (!$allUserConfig['open']) { //如果未启用，直接返回
            return $query;
        }
        // 如果是超大储位推荐的话，那么无视这些密集区配置，直接按照超大储位的查询逻辑来查储位
        if ($isLargeVolume) {
            return $query;
        }
        // 存在配置
        if (isset($allUserConfig[$userId]) && isset($allUserConfig[$userId][$warehouseId])) {
            $userConfig = $allUserConfig[$userId][$warehouseId];
            $query->where('container_id', '>=', $userConfig['start'])
                ->where('container_id', '<=', $userConfig['end']);
        } else {
            // 该用户没有配置，那么则需要排除掉已经被配置的储位
            foreach ($allUserConfig as $config) {
                if (isset($config[$warehouseId])) {
                    $query->WhereNotBetween('container_id', [$config[$warehouseId]['start'], $config[$warehouseId]['end']]);
                }
            }
        }
        return $query;
    }
}
