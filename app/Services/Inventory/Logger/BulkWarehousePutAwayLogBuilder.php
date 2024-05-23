<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;

class BulkWarehousePutAwayLogBuilder extends BulkWarehouseInventoryBuilder
{
    public function saveLog()
    {
        $boxIds = collect($this->changedStorages)->pluck('boxId')->all();
        $itemIds = collect($this->changedStorages)->pluck('itemId')->all();
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        $commodity = $this->getCommodity();
        $bulkWarehouseBox = $this->getBox();

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];

            // 如果有小包商品则追加来源商品日志
            if ($commodity) {
                $meta['from_commodity_id'] = $commodity->id;
            }

            if ($bulkWarehouseBox) {
                $meta['box'] = $bulkWarehouseBox->trackingNumber();
                $meta['user_id'] = $bulkWarehouseBox->userId();
                $meta['type'] = $bulkWarehouseBox->storageType();
            }

            if (!empty($boxIds)) {
                $meta['boxIds'] = implode(',', $boxIds);
            }

            if (!empty($itemIds)) {
                $meta['itemIds'] = implode(',', $itemIds);
            }

            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => implode(',', $containerIds),
                'container' => $containers,
                'change-type' => $this->changeType,
            ], $meta);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));

            if (isset($meta['entry_id'])) {
                $logger->setEntryId($meta['entry_id']);
            }

            if (isset($meta['entry_no'])) {
                $logger->setEntryNo($meta['entry_no']);
            }

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            if ('container' == $this->saveType) {
                $container = BulkWarehouseStorage::query()->find($logger->getContainerId());
                $container->bulkWarehouseLogs()->save($log);
            } elseif ('commodity' == $this->saveType) {
                $commodity->warehouseLogs()->save($log);
            }
        }
    }
}
