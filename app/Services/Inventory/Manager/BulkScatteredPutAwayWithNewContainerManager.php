<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;

class BulkScatteredPutAwayWithNewContainerManager extends InventoryManager
{
    // 库存变更业务: 大宗零星上架 - 上架到新储位
    public function __construct(BulkWarehouseBox $box, int $count)
    {
        $this->inventoryable = $box;
        $this->inventoryChangeCount = $count;
    }

    public function saveInventories()
    {
        /** @var BulkWarehouseBox $bulkWarehouseBox */
        $bulkWarehouseBox = $this->inventoryable;

        /** @var BulkCommodity $commodity */
        $commodity = $bulkWarehouseBox->getMeta('commodity');

        $before_count = $commodity->warehouseMountedCountRealTime($bulkWarehouseBox->warehouseId());

        // 储位变更
        // 大宗/退仓 储位/Box/BoxItems的占用
        $container = BulkWarehouseStorage::putAway($bulkWarehouseBox);

        // log记录
        $logString = "特殊上架 | 储位:{$container->id},类型:{$container->type},来源:{$container->source},商品:{$commodity->id},上架到大批次:{$bulkWarehouseBox->getMeta('storageBatch')->id},数量{$this->inventoryChangeCount}";
        Helper::writeLog('bulk-scatter', $logString);

        $logger = new BulkWarehouseInventoryLogger();
        $logger->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]);
        $logger->setBulkCommodity($commodity);
        $logger->setBeforeQuantity($before_count);
        $logger->setAddQuantity($this->inventoryChangeCount);
        $logger->setContainerId($container->id);
        $logger->setContainers($container->container_id);
        $logger->setWarehouseId($bulkWarehouseBox->warehouseId());
        $builder = new BulkScatteredPutAwayLogBuilder();
        $builder->setChangedLog($logger);
        $builder->saveLog();

        // 增加仓库统计总数
        $commodity->addWarehouseMountedCount($this->inventoryChangeCount, $bulkWarehouseBox->warehouseId());
    }
}
