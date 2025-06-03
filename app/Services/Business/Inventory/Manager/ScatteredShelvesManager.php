<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\InventoryLog;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\PutawayWarehouseStorageBatch;
use App\Services\Business\Inventory\WarehouseManager;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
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
     * 零星上架
     * @param array $shelvesData 上架参数
     * @param int $warehouseId 仓库ID
     * @return array
     */
    public static function putAway($shelvesData, $warehouseId)
    {
        $res = [];
        $userId = 0;
        $commodityId = 0;

        /** @var string $now */
        $now = Carbon::now();
        DB::transaction(function () use ($shelvesData, $warehouseId, &$res, $now, &$userId, &$commodityId) {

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

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $commodity->user_id;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
            $storageBatch->source_id = $commodity->id;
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
                        ]
                    )
                );
                $manager->setMeta($commodityId);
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
