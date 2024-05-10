<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use Illuminate\Support\Facades\DB;
use LogicException;

class BulkScatteredPutAwayManager extends InventoryManager
{
    // 库存变更业务: 大宗零星上架
    public function __construct(BulkStorageBoxItem $boxItem, int $count)
    {
        $this->inventoryable = $boxItem;
        $this->inventoryChangeCount = $count;
    }

    public function saveInventories()
    {
        DB::transaction(function () {
            try {
                /** @var BulkStorageBoxItem $putOnItem */
                $putOnItem = $this->inventoryable;

                /** @var BulkWarehouseStorage $container */
                $container = $putOnItem->container();

                /** @var BulkCommodity $commodity */
                $commodity = $putOnItem->commodity;

                $before_count = self::beforeCount($commodity->id, $container->warehouse_id);
                $putOnItem->count += $this->inventoryChangeCount;
                $putOnItem->mounted_count += $this->inventoryChangeCount;
                $putOnItem->save();

                $log = "储位:{$container->id},类型:{$container->type},来源:{$container->source},商品:{$putOnItem->commodity_id},上架到批次:{$putOnItem->id},数量{$this->inventoryChangeCount}";
                Helper::writeLog('bulk-scatter', $log);
                // 增加仓库统计总数
                $commodity->addWarehouseMountedCount($this->inventoryChangeCount, $container->warehouse_id);

                //写出入库日志
                $logger = new BulkWarehouseInventoryLogger();
                $logger->setMeta([]);
                $logger->setBulkCommodity($commodity);
                $logger->setBeforeQuantity($before_count);
                $logger->setAddQuantity($this->inventoryChangeCount);
                $logger->setContainerId((string)$container->id);
                $logger->setContainers($container->container_id);
                $logger->setWarehouseId($container->warehouse_id);
                $builder = new BulkScatteredPutAwayLogBuilder();
                $builder->setChangedLog($logger);
                $builder->saveLog();
            } catch (LogicException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    /**
     * 取得上架之前的数量
     */
    public static function beforeCount($commodity_id, $warehouse_id)
    {
        $box_items = BulkStorageBoxItem::query()
            ->where([
                'commodity_id' => $commodity_id
            ])
            ->with([
                'box',
                'box.container'
            ])
            ->orderBy('put_on_at', 'desc')
            ->get()
            ->filter(function ($item) use ($warehouse_id) {
                return $item->container()->warehouse_id == $warehouse_id;
            });

        return $box_items->sum('mounted_count');
    }
}
