<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\InventoryLog;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\PutawayWarehouseStorageBatch;
use App\Services\Business\Inventory\WarehouseManager;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Helper;

class ScatteredShelvesManager extends InventoryManager
{
    // 库存变更业务: 零星上架
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
        $sourceId = isset($this->externalData['commodity_id']) ? $this->externalData['commodity_id'] : null;
        $storageBatch = $this->externalData['storageBatch'];
        $now = $this->externalData['now'];
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            $this->getMeta(),
            null,
            $sourceId,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
            $storageBatch,
            $now,
            $containerType
        );

        return $this->result;
    }

    /**
     * 零星上架成功后执行的操作
     * 主要用来处理头程预处理相关的数据
     * @return void
     */
    public function doInventorySuccess()
    {
        $isPreprocess = $this->externalData['isPreprocess'] ?? null;
        if (!$isPreprocess) {
            return;
        }
        // 拿取对应头程数据
        $entryId = $this->externalData['entryId'];
        $boxId = $this->externalData['boxId'];

        // 如果是预处理上架 则需要修改头程已经上架的数量，以及将对应上架数量填入头程的箱子中
        $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inbound) {
            throw new LogicException(Helper::trans('scattered-shelves-manager.inbound-order-not-exists'));
        }
        $box = $inbound->boxes()->where('boxId', $boxId)->first();
        if (!$box) {
            throw new LogicException(Helper::trans('scattered-shelves-manager.inbound-order-box-not-exists'));
        }

        // 头程已上架数量修改
        $inbound->item_mounted_count += $this->inventoryChangeCount;
        $inbound->item_real_count += $this->inventoryChangeCount;
        $inbound->save();

        // 产品是否在箱子内的判断已经在控制层做过判断了，此处直接查询到进行数据修改
        $item = $box->items()->where('commodity_id', $this->inventoryable->id)->first();
        $item->real_count += $this->inventoryChangeCount;
        $item->mounted_count += $this->inventoryChangeCount;
        $item->save();
    }

    /**
     * 零星上架
     * @param array $shelvesData 上架参数
     * @param int $warehouseId 仓库ID
     * @param bool|null $isPreprocess 是否零星预处理上架，默认否
     * @param string|null $entryId 入库单ID
     * @param string|null $boxId 入库单箱子号
     * @return array
     */
    public static function putAway($shelvesData, $warehouseId, $isPreprocess = null, $entryId = null, $boxId = null)
    {
        $res = [];
        $userId = 0;
        $commodityId = 0;

        /** @var string $now */
        $now = Carbon::now();
        DB::transaction(function () use (
            $shelvesData,
            $warehouseId,
            &$res,
            $now,
            $isPreprocess,
            $entryId,
            $boxId,
            &$userId,
            &$commodityId
        ) {
            // 零星上下架 每次都是上架一个商品，这里从传入数据中拿到商品信息
            $commodityId = collect($shelvesData)->pluck('commodity_id')->unique()->toArray()[0];

            /** @var Commodity|null $commodity */
            $commodity = Commodity::query()
                ->find($commodityId);
            if (!isset($commodity)) {
                throw new LogicException(Helper::trans('scattered-shelves.put-away.commodity-not-exist', [
                    'commodityId' => $commodityId
                ]));
            }

            $userId = $commodity->user_id;

            $source = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
            $sourceId = $commodity->id;
            if ($entryId) {
                $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
                $source = InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY;
                $sourceId = $inbound->id;
            }

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $commodity->user_id;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = $source;
            $storageBatch->source_id = $sourceId;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            foreach ($shelvesData as $data) {
                $storageArea = $data['storage_area'];
                $maxcount = $data['maxcount'];
                $containerId = $data['container_id'];
                $commodityId = $data['commodity_id'];

                $commodity = Commodity::query()
                    ->find($commodityId);
                if (!isset($commodity)) {
                    throw new LogicException(Helper::trans('scattered-shelves.put-away.commodity-not-exist', [
                        'commodityId' => $commodityId
                    ]));
                }
                /** @var Commodity $commodity */
                $commodity->transferCount = $data['count'];

                // 库存变更
                /** @var WarehouseEntryManager $manager */
                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY);
                $manager->setExternalData(
                    array_merge(
                        $data,
                        [
                            'warehouse_id' => $warehouseId,
                            'commodity_id' => $commodityId,
                            'storageBatch' => $storageBatch,
                            'now' => $now,
                            'isPreprocess' => $isPreprocess,
                            'entryId' => $entryId,
                            'boxId' => $boxId,
                        ]
                    )
                );
                // @codingStandardsIgnoreLine
                $manager->setMeta($entryId ? '头程号：' . $entryId : $commodityId);
                $manager->setStorageArea($storageArea); // 设置区域
                $manager->setMaxcount($maxcount);  // 最大发货数量
                $manager->setContainerId($containerId);  // 储位编号
                $manager->doInventory();
                $res[$commodityId] = $manager->result;
            }
        });

        // 关联仓库-客户、仓库-商品
        WarehouseUser::createWarehouseUserRelation($warehouseId, $userId);
        WarehouseCommodity::createWarehouseCommodityRelation($warehouseId, $commodityId);

        return $res;
    }
}
