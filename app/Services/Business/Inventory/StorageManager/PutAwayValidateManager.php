<?php

namespace App\Services\Business\Inventory\StorageManager;

use App\Helper;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Warehouse;
use App\WarehouseStorage;

/**
 * 此类负责越来越复杂的上架之前的数据验证
 * 以后新增的上架数据验证也添加到这里来
 *
 * 1. 不是首次上架如果摆放了流通区，那么查看是否有密集区，如果有报错
 * 2. 不可以占用多个流通区
 * 3. 传递的储位 和储位区域要能对应的上
 * 4. 同个储位不能占用多个商品
 * 5. 上架的商品数量 + 储位已有的数量 不能大于储位容量
 * 6. 如果是首次上架，那么记录上架区域
 * 7. 如果是首次上架密集区，那么查看流通区是否放满了，没放满则要求放满
 * 8. 商品首次上架，如果上架的有流通区和密集区，那么流通区要放满
 *
 * 本类的一切验证错误都以 异常的形式返回
 */
class PutAwayValidateManager
{
    // 需要上架的商品数据
    public $shelvesData;
    // 仓库ID
    public $warehouseId;
    // 是否转运的标识
    public $isTransport;

    // 验证子类，通过子类里面各项属性调控来进行验证
    public $validateClass;

    public function __construct($shelvesData, $warehouseId, $isTransport)
    {
        $this->shelvesData = $shelvesData;
        $this->warehouseId = $warehouseId;
        $this->isTransport = $isTransport;

        $this->validateClass = new class {
            public $shelvesData;
            public $shelves;
            public $warehouseId;

            // 需要上架的储位编号
            private string $containerId;
            // 需要上架的商品ID
            private int|null $commodityId;
            // 需要上架的对应发货区域
            private string $storageArea;
            // 上架储位需要设置的最大容量
            private int $maxcount;
            // 上架数量
            private int $count;
            // 商品SKU
            private string|null $sku;
            // 需要上架的储位实例
            public WarehouseStorage|null $container;
            // 商品的发货区域
            public CommodityWarehouse|null $commodityStorageArea;
            // 商品是否是首次上架
            public bool $isFirstPut;

            public function init(): void
            {
                // 拿取基础信息
                $this->containerId = $this->shelves['container_id'];
                $this->commodityId = $this->shelves['commodity_id'] ?? null;
                $this->storageArea = $this->shelves['storage_area'];
                $this->maxcount = intval($this->shelves['maxcount'] ?? 0);
                $this->count = intval($this->shelves['count'] ?? 0);
                $this->sku = $this->shelves['SKU'] ?? null;
            }

            /**
             * 验证基础数据是否存在错误
             */
            public function validateBaseData(): void
            {
                // 查询提交的储位是否在系统内
                if (empty($this->container)) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-base-data.container-not-exist', ['containerId' => $this->containerId]));
                }
                // 上架，如果商品数量大于最大容量进行报错
                if ($this->count > $this->maxcount) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-base-data.container-over-capacity', ['containerId' => $this->containerId]));
                }
                if (!empty($this->container->commodity_id)) {
                    if ($this->container->commodity_id != $this->commodityId) {
                        throw new InventoryException(Helper::trans('put-away-validate-manager.validate-base-data.container-occupied', ['containerId' => $this->containerId]));
                    }
                    if (($this->container->total_mounted_count + $this->count) > $this->maxcount) {
                        throw new InventoryException(Helper::trans('put-away-validate-manager.validate-base-data.container-over-capacity-2', ['containerId' => $this->containerId]));
                    }
                }
                // 验证下当前上架是否是上架不符合要求的储位
                // 比如非转运的上架 不可能上架转运储位
                if ($this->container->is_transport && !is_null($this->container->commodity_id)) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-base-data.container-transport-only', ['containerId' => $this->containerId]));
                }
            }

            /**
             * 首次上架公共校验,
             * 返回发货区域，这里需要记录下首次上架商品的发货区域，后续要记录商品的发货区域
             */
            public function validateFirstPutAway(): null|string
            {
                if (!$this->isFirstPut) {
                    return null;
                }

                return $this->storageArea;
            }

            /**
             * 首次上架流通区的校验
             */
            public function validateFirstPutAwayRack(): void
            {
                if (!$this->isFirstPut || $this->storageArea != Warehouse::AREA_RACK) {
                    return;
                }

                $commodityId = $this->commodityId;
                // 如果是首次上架， 如果上架的是流通区，那么查看是否给流通区占满了
                // 如果没有占满，那么查看是否同时也上架了密集区，如果上架的有密集区，那么进行报错
                if ($this->count < $this->maxcount) {
                    $exits = collect($this->shelvesData)->filter(function ($row) use ($commodityId) {
                        return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_STACK);
                    })->isNotEmpty();
                    if ($exits) {
                        throw new InventoryException(Helper::trans('put-away-validate-manager.validate-first-put-away-rack.rack-must-full-first-time', ['sku' => $this->sku]));
                    }
                }

                // 查看下 发货区域，如果发货区域是密集区，那么流通区是不能上的
                if (
                    !empty($this->commodityStorageArea)
                    && $this->commodityStorageArea->storage_area == Warehouse::AREA_STACK
                ) {
                    // 如果发货区域密集区存在，那么任何情况 流通区都不能在上架了
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-first-put-away-rack.stack-only', ['sku' => $this->sku]));
                }

                // 如果未有发货区域，但是用户配置独占密集区，那么也不能上架流通区
                $commodity = PutAwayValidateManager::getCommodityAndCheckExist($this->commodityId);
                if (
                    empty($this->commodityStorageArea?->storage_area)
                    && WarehouseStorage::canOnlyPutAwayToStackContainer($commodity->user_id, $this->warehouseId)
                ) {
                    $allUserConfig = config('stack_storage');
                    $userConfig = $allUserConfig[$commodity->user_id][$this->warehouseId];
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-first-put-away-rack.stack-only-config', [
                        'userId' => $commodity->user_id,
                        'start' => $userConfig['start'],
                        'end' => $userConfig['end']
                    ]));
                }
            }

            /**
             * 首次上架密集区的校验
             */
            public function validateFirstPutAwayStack(): void
            {
                if (!$this->isFirstPut || $this->storageArea != Warehouse::AREA_STACK) {
                    return;
                }

                $commodityId = $this->commodityId;
                // 首次上架密集区，查看是否有发货区域， 如果发货区域是流通区 那么需要将流通区放满，才能上密集区
                $isValidate = false;
                $commodity = PutAwayValidateManager::getCommodityAndCheckExist($this->commodityId);
                if (WarehouseStorage::canOnlyPutAwayToStackContainer($commodity->user_id, $this->warehouseId)) {
                    $isValidate = false; //配置了密集区独占的情况下，不需要放流通区，也就不需要经过后面的验证
                } elseif (
                    !empty($this->commodityStorageArea)
                    && $this->commodityStorageArea->storage_area == Warehouse::AREA_RACK
                ) {
                    $isValidate = true;
                }

                // 此种情况需要保证流通区放满才可以放密集区
                if ($isValidate) {
                    $exits = collect($this->shelvesData)->filter(function ($row) use ($commodityId) {
                        return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                    })->isNotEmpty();
                    // 本次上架没有上到流通区
                    if (!$exits) {
                        throw new LogicException(Helper::trans('put-away-validate-manager.validate-first-put-away-stack.rack-must-full', [
                            'sku' => $this->sku
                        ]));
                    }
                    // 如果有往流通区上，那么判断流通区放满了没有
                    $shelvesCount = collect($this->shelvesData)->filter(function ($row) use ($commodityId) {
                        return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                    })->sum('count');
                    // 拿到设置的储位最大容量
                    $shelvesMaxCount = collect($this->shelvesData)->filter(function ($row) use ($commodityId) {
                        return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                    })->first();
                    $shelvesMaxCount = $shelvesMaxCount['maxcount'];
                    if ($shelvesCount < $shelvesMaxCount) {
                        throw new LogicException(Helper::trans('put-away-validate-manager.validate-first-put-away-stack.rack-must-full', [
                            'sku' => $this->sku
                        ]));
                    }
                }
            }

            /**
             * 后续上架流通区的校验
             */
            public function validateFollowUpPutAwayRack(): void
            {
                if ($this->isFirstPut || $this->storageArea != Warehouse::AREA_RACK) {
                    return;
                }

                // 后续上架流通区，如果系统中已经有密集区储位 && 已有流通区储位，那么不能上架
                $containerStack = WarehouseStorage::query()
                    ->where('warehouse_id', $this->warehouseId)
                    ->where('commodity_id', $this->commodityId)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->exists();
                $containerRack = WarehouseStorage::query()
                    ->where('warehouse_id', $this->warehouseId)
                    ->where('commodity_id', $this->commodityId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->exists();
                if ($containerStack && $containerRack) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-follow-up-put-away-rack.stack-exists', ['sku' => $this->sku]));
                }

                $containerRack = WarehouseStorage::query()
                    ->where('warehouse_id', $this->warehouseId)
                    ->where('commodity_id', $this->commodityId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('container_id', '!=', $this->containerId)
                    ->exists();
                if ($containerRack) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-follow-up-put-away-rack.single-rack-only', ['sku' => $this->sku]));
                }

                // 查看下 发货区域，如果发货区域是密集区，那么流通区是不能上的
                if (
                    !empty($this->commodityStorageArea)
                    && $this->commodityStorageArea->storage_area == Warehouse::AREA_STACK
                ) {
                    // 如果发货区域密集区存在，那么任何情况 流通区都不能在上架了
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-follow-up-put-away-rack.stack-only', ['sku' => $this->sku]));
                }
            }

            /**
             * 后续上架密集区的校验
             */
            public function validateFollowUpPutAwayStack(): void
            {
                if ($this->isFirstPut || $this->storageArea != Warehouse::AREA_STACK) {
                    return;
                }

                $commodityId = $this->commodityId;
                // 后续上架密集区，如果发货储位是流通区，那么查看下 是否还没有密集区，并且 流通区还没放满，
                // 如果还没有放过密集区，并且流通区还没放满，那么则要流通区放满才可以上密集区
                // 后续上架肯定有发货区域
                if ($this->commodityStorageArea->storage_area == Warehouse::AREA_RACK) {
                    // 判断是否没有密集区
                    $exits = WarehouseStorage::query()
                        ->where([
                            'warehouse_id' => $this->warehouseId,
                            'commodity_id' => $this->commodityId,
                            'storage_area' => Warehouse::AREA_STACK,
                        ])
                        ->exists();
                    if (!$exits) {
                        // 那么这时候 需要验证下， 本次上架是否给流通区放满了，不然不能上密集区
                        $containerRack = WarehouseStorage::query()
                            ->where('warehouse_id', $this->warehouseId)
                            ->where('commodity_id', $this->commodityId)
                            ->where('storage_area', Warehouse::AREA_RACK)
                            ->first();

                        if ($containerRack->getCapacityStatus() != WarehouseStorage::CAPACITY_STATUS_FULL) {
                            // 如果储位容量不是满的，则查看本次上架的是否有次流通区的商品。看看加起来是否能满
                            $sumCount = collect($this->shelvesData)->filter(function ($row) use ($containerRack, $commodityId) {
                                return ($row['commodity_id'] == $commodityId && $row['container_id'] == $containerRack->container_id);
                            })->sum('count');
                            // 如果本次还准备上架此储位的商品数量 还是没有放满，那么进行报错
                            if ($sumCount + intval($containerRack->total_mounted_count) < intval($containerRack->maxcount)) {
                                throw new LogicException(Helper::trans('put-away-validate-manager.validate-first-put-away-stack.rack-must-full', [
                                    'sku' => $this->sku
                                ]));
                            }
                        }
                    }
                }
            }

            /**
             * 上架流通区通用校验
             * @return void
             */
            public function validatePutAwayRack(): void
            {
                if ($this->storageArea != Warehouse::AREA_RACK) {
                    return;
                }
            }

            /**
             * 上架密集区通用校验
             * @return void
             */
            public function validatePutAwayStack(): void
            {
                if ($this->storageArea != Warehouse::AREA_STACK) {
                    return;
                }
                // 如果是上架到密集区，要根据 config/stack_storage.php 来校验，该用户是否能上到这个区域
                $commodity = PutAwayValidateManager::getCommodityAndCheckExist($this->commodityId);
                /**
                 * @psalm-suppress UndefinedMagicMethod
                 */
                $this->container->canPutAwayToStackContainer($commodity->user_id);
            }

            /**
             * 验证转运相关的一些合法性
             * @return void
             */
            public function validateTransport(): void
            {
                // 首先，转运上架的储位必须存在
                // 其次上架的储位必须是未放满的状态
                $storage = WarehouseStorage::query()
                    ->where([
                        'storage_area' => $this->storageArea,
                        'container_id' => $this->containerId,
                        'warehouse_id' => $this->warehouseId,
                    ])
                    ->first();
                if (empty($storage)) {
                    throw new LogicException(Helper::trans('put-away-validate-manager.validate-transport.container-not-exist', [
                        'containerId' => $this->containerId
                    ]));
                }
                // 如果此储位已经放满且commodity_id is not null，那么不能继续上架
                if (!is_null($storage->commodity_id) && boolval($storage->is_full) === true) {
                    throw new LogicException(Helper::trans('put-away-validate-manager.validate-transport.container-full', [
                        'containerId' => $this->containerId
                    ]));
                }

                // 转运不可以上到流通区
                if ($this->storageArea == Warehouse::AREA_RACK) {
                    throw new LogicException(Helper::trans('put-away-validate-manager.validate-transport.cannot-put-to-rack', [
                        'containerId' => $this->containerId
                    ]));
                }

                // 验证下当前上架是否是上架不符合要求的储位
                // 比如转运的上架 不可能上架非转运储位
                if (!$storage->is_transport && !is_null($storage->commodity_id)) {
                    throw new InventoryException(Helper::trans('put-away-validate-manager.validate-transport.non-transport-container', ['containerId' => $this->containerId]));
                }
            }
        };
    }

    /**
     * 开始执行验证入口
     * @return void
     */
    public function validateMain(): void
    {
        // 转运的情况额外判断，转运现在的判断项比较少，所以先不沿用非转运提前准备数据的形式，直接进行验证
        if ($this->isTransport) {
            foreach ($this->shelvesData as $shelves) {
                // 初始化检测子类
                $validateClass = new $this->validateClass();
                $validateClass->shelves = $shelves;
                $validateClass->warehouseId = $this->warehouseId;
                $validateClass->shelvesData = $this->shelvesData;
                // 初始化基础数据
                $validateClass->init();
                // 验证转运区相关逻辑
                $validateClass->validateTransport();
            }
            return;
        }
        // 非转运情况下， 多个产品如果选择上架的储位是同一个，那么进行报错
        $groupedData = collect($this->shelvesData)
            ->groupBy(function ($item) {
                return $item['container_id'] . '|' . $item['storage_area'];
            });
        $errors = $groupedData->filter(function ($group) {
            return $group->pluck('commodity_id')->unique()->count() > 1;
        })->map(function ($group) {
            return $group->pluck('commodity_id')->all();
        });
        if ($errors->isNotEmpty()) {
            $commodityBarCodes = Commodity::query()->whereIn('id', $errors->first())->pluck('barCode')->all();
            throw new InventoryException(Helper::trans('put-away-validate-manager.validate-main.same-container', ['barCodes' => implode('、', $commodityBarCodes)]));
        }

        // 批量查出来的商品发货区域，减少查询次数
        $commodityWarehouseArea = CommodityWarehouse::query()
            ->where('warehouse_id', $this->warehouseId)
            ->whereIn('commodity_id', collect($this->shelvesData)->pluck('commodity_id')->toArray())
            ->get()
            ->keyBy('commodity_id');

        // 批量查询本次需要上架的储位，减少查询次数
        // 分为两次查询，一种是密集区的储位批量查询，一种是流通区储位批量查询
        $warehouseStorageContainerRackList = WarehouseStorage::query()
            ->where([
                'warehouse_id' => $this->warehouseId,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->whereIn(
                'container_id',
                collect($this->shelvesData)->filter(function ($row) {
                    return $row['storage_area'] == Warehouse::AREA_RACK;
                })->pluck('container_id')->toArray()
            )
            ->get()
            ->keyBy('container_id');
        $warehouseStorageContainerStackList = WarehouseStorage::query()
            ->where([
                'warehouse_id' => $this->warehouseId,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->whereIn(
                'container_id',
                collect($this->shelvesData)->filter(function ($row) {
                    return $row['storage_area'] == Warehouse::AREA_STACK;
                })->pluck('container_id')->toArray()
            )
            ->get()
            ->keyBy('container_id');

        // 批量查询是否是首次上架，减少查询次数
        $isFirstPutList = WarehouseStorage::query()
            ->where('warehouse_id', $this->warehouseId)
            ->whereIn('commodity_id', collect($this->shelvesData)->pluck('commodity_id')->toArray())
            ->get()
            ->keyBy('commodity_id');

        // 商品首次上架 记录发货区域
        $firstCommodityAndArea = [];
        // 记录下商品对应的上架区域，方便一会判断是否有一个商品上架多个流通区的情况
        $commodityAndArea = [];
        foreach ($this->shelvesData as $shelves) {
            // 记录下商品对应的上架区域，方便一会判断是否有一个商品上架多个流通区的情况
            $commodityAndArea[$shelves['commodity_id']][] = $shelves['storage_area'];

            // 初始化检测子类
            $validateClass = new $this->validateClass();
            $validateClass->shelves = $shelves;
            $validateClass->warehouseId = $this->warehouseId;
            $validateClass->shelvesData = $this->shelvesData;
            // 从批量查询中拿取值，减少查询次数
            $validateClass->commodityStorageArea = $commodityWarehouseArea[$shelves['commodity_id']] ?? null;
            if ($shelves['storage_area'] == Warehouse::AREA_RACK) {
                $validateClass->container = $warehouseStorageContainerRackList[$shelves['container_id']] ?? null;
            } else {
                $validateClass->container = $warehouseStorageContainerStackList[$shelves['container_id']] ?? null;
            }
            // 从批量查询中拿取是否是第一次上架的值，减少查询次数
            $validateClass->isFirstPut = empty($isFirstPutList[$shelves['commodity_id']]);

            // 初始化基础数据
            $validateClass->init();

            // 验证基础数据是否存在错误
            $validateClass->validateBaseData();

            // 首次上架公共校验
            $storageArea = $validateClass->validateFirstPutAway();
            // 后续存储商品的发货区域
            if ($storageArea) {
                $firstCommodityAndArea[$shelves['commodity_id']][] = $storageArea;
            }

            /**
             * 以下两个校验只会校验其中一项
             */
            // 上架流通区通用检验
            $validateClass->validatePutAwayRack();
            // 上架密集区通用校验
            $validateClass->validatePutAwayStack();

            /**
             * 以下四个流程的检验只会检查其中一项
             */
            // 首次上架流通区的检验
            $validateClass->validateFirstPutAwayRack();
            // 首次上架密集区的校验
            $validateClass->validateFirstPutAwayStack();
            // 后续上架流通区的校验
            $validateClass->validateFollowUpPutAwayRack();
            // 后续上架密集区的校验
            $validateClass->validateFollowUpPutAwayStack();
        }
        // 检验同一批上架， 是否有一个商品上架多个流通区的情况
        foreach ($commodityAndArea as $item) {
            $counted = array_count_values($item);
            if (isset($counted[Warehouse::AREA_RACK]) && $counted[Warehouse::AREA_RACK] > 1) {
                throw new InventoryException(Helper::trans('put-away-validate-manager.validate-main.single-rack-only'));
            }
        }

        // 记录商品发货区域
        foreach ($firstCommodityAndArea as $commodityId => $item) {
            $storageArea = in_array(Warehouse::AREA_RACK, $item) ? Warehouse::AREA_RACK : Warehouse::AREA_STACK;

            $exits = !empty($commodityWarehouseArea[$commodityId]);
            // 如果本商品在此仓库已经有过发货区域，那么不记录
            if (!$exits || $commodityWarehouseArea[$commodityId]->storage_area == "") {
                // 如果配置了用户独占密集区，则发货区域也设置为密集区
                $commodity = PutAwayValidateManager::getCommodityAndCheckExist($commodityId);
                if (WarehouseStorage::canOnlyPutAwayToStackContainer($commodity->user_id, $this->warehouseId)) {
                    $storageArea = Warehouse::AREA_STACK;
                }
                /**
                 * @var CommodityWarehouse $commodityWarehouse
                 */
                $commodityWarehouse = CommodityWarehouse::query()->where([
                    'warehouse_id' => $this->warehouseId,
                    'commodity_id' => $commodityId,
                ])->first();
                if ($commodityWarehouse) {
                    // 存在则判断发货区域是否需要更新
                    if ($commodityWarehouse->storage_area != $storageArea) {
                        $commodityWarehouse->storage_area = $storageArea;
                        $commodityWarehouse->save();
                    }
                } else {
                    // 不存在则进行保存
                    $model = new CommodityWarehouse();
                    $model->warehouse_id = $this->warehouseId;
                    $model->storage_area = $storageArea;
                    $model->commodity_id = $commodityId;
                    $model->save();
                }
            }
        }
    }

    /**
     * @param int|string $commodityId
     * @throws LogicException
     */
    public static function getCommodityAndCheckExist($commodityId)
    {
        $commodity = Commodity::query()->find($commodityId);
        if (!is_null($commodity)) {
            return $commodity;
        }
        throw new LogicException(Helper::trans('put-away-validate-manager.get-commodity-and-check-exist.not-found', [
            'commodityId' => $commodityId
        ]));
    }
}
