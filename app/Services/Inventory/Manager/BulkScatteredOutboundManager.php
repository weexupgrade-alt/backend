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

class BulkScatteredOutboundManager extends InventoryManager
{
    // 库存变更业务: 大宗零星下架
    public function __construct(BulkCommodity $bulkCommodity, int $count, int $containerId)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $count;
        $this->container_id = $containerId;
    }

    public function saveInventories()
    {
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = $this->inventoryable;
        $container_id = $this->container_id;
        $count = $this->inventoryChangeCount;

        $box_items = BulkStorageBoxItem::query()
            ->where([
                'commodity_id' => $bulkCommodity->id
            ])
            ->with([
                'box',
                'box.container'
            ])
            ->where('mounted_count', '>', 0)
            ->orderBy('put_on_at', 'asc')->get() //因为先进先出的原则，先从最老的批次扣减
            ->filter(function ($item) use ($container_id) {
                return $item->container()->id == $container_id;
            });

        DB::transaction(function () use ($container_id, $bulkCommodity, $box_items, $count) {
            $commodity = BulkCommodity::findOrFail($bulkCommodity->id);
            /** @var BulkWarehouseStorage $container */
            $container = $box_items->first()->container();
            $before_count = $this->beforeCount($bulkCommodity->id, $container->warehouse_id);
            try {
                $left_count = $count;
                /** @var BulkStorageBoxItem $box_item */
                foreach ($box_items as $box_item) { //按照先进先出原则，减去数量
                    if ($left_count == 0) {
                        break;
                    }
                    $deduceCount = $box_item->mounted_count > $left_count ? $left_count : $box_item->mounted_count; //这个批次减去的数量
                    $left_count = $left_count - $deduceCount;
                    $box_item->mounted_count -= $deduceCount;
                    $box_item->save();
                }

                /** @var BulkWarehouseStorage $container */
                $container = BulkWarehouseStorage::find($container_id);

                /** @var BulkCommodity $bulk_commodity */
                $bulk_commodity = BulkCommodity::find($bulkCommodity->id);
                $logger = new BulkWarehouseInventoryLogger();
                $logger->setMeta([]);
                $logger->setBulkCommodity($bulk_commodity);
                $logger->setBeforeQuantity($before_count);
                $logger->setDeduceQuantity($count);
                $logger->setContainerId((string)$container->id);
                $logger->setContainers($container->container_id);
                $logger->setWarehouseId($container->warehouse_id);
                $builder = new BulkScatteredPutAwayLogBuilder();
                $builder->setChangedLog($logger);
                $builder->saveLog();

                $log = "储位:{$container_id},类型:{$container->type},来源:{$container->source},商品:{$bulkCommodity->id},下架数量{$count}";
                Helper::writeLog('bulk-scatter', $log);

                //如果都已经走完了，尝试释放 box
                if ($box_items->sum('mounted_count') == 0) {
                    $box_items->each(function ($item) {
                        // 因为 box 和 item 为一对多的关系，也许 box 已经被之前的 item 释放了，所以这里判断下，避免出现 box 为 null的情况
                        if ($item->box) { /** @phpstan-ignore-line */
                            $item->box->tryRelease();
                        }
                    });

                    //如果 container 里 box 都空了，释放 container
                    if ($container->storageBoxes()->count() == 0) {
                        $container->tryRelease();
                    }
                }

                // 减少仓库统计总数
                $commodity->deduceWarehouseMountedCount($count, $container->warehouse_id);
            } catch (LogicException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    /**
     * 取得下架之前的数量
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
