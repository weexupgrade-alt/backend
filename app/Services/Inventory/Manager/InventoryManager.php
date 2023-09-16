<?php

namespace App\Services\Inventory\Manager;

use App\Exceptions\InventoryException;
use App\Services\Inventory\Logger\BulkWarehouseInventoryBuilder;
use App\Services\Inventory\Logger\BulkWarehouseStorageOutboundLogBuilder;
use App\Services\Inventory\Logger\LogBuilder;
use App\Services\Inventory\Logger\Logger;

class InventoryManager
{
    protected $inventoryable = null;
    protected $inventoryChangeCount = 0;
    protected $warehouseManager = null;
    protected $bulkWarehouseManager = null;
    protected $inventoryOwner = null;

    protected BulkWarehouseInventoryBuilder $loggerBuilder;

    protected $meta = [];
    protected $externalData = [];

    protected $storageArea = ''; // 储位区域
    protected $maxcount = 0;  // 最大存放数量
    protected $container_id;  // 储位编号

    // 对外开放的库存变更执行结果
    public $result = null;

    public function __construct($inventoryable, $inventoryChangeCount)
    {
        $this->inventoryable = $inventoryable;
        $this->inventoryChangeCount = $inventoryChangeCount;
    }

    public function setContainerId($containerId)
    {
        $this->container_id = $containerId;
    }

    public function getContainerId()
    {
        return $this->container_id;
    }

    public function setMaxcount($maxcount)
    {
        $this->maxcount = $maxcount;
    }

    public function getMaxcount()
    {
        return $this->maxcount;
    }

    public function setStorageArea($storageArea)
    {
        $this->storageArea = $storageArea;
    }

    public function getStorageArea()
    {
        return $this->storageArea;
    }

    public function setOwner($inventoryOwner)
    {
        $this->inventoryOwner = $inventoryOwner;
    }

    public function setMeta($meta)
    {
        $this->meta = $meta;
    }

    public function getMeta($original = false)
    {
        if ($original) {
            return $this->meta;
        }
        if (is_array($this->meta)) {
            return implode(';', $this->meta);
        }

        return $this->meta;
    }

    public function setMetaValue($key, $value)
    {
        $this->meta[$key] = $value;
    }

    public function getMetaValue($key, $value = null)
    {
        if (!isset($this->meta[$key])) {
            $this->meta[$key] = $value;
        }
        return $this->meta[$key];
    }

    public function setExternalData($data)
    {
        $this->externalData = $data;
    }

    public function saveInventoryLog()
    {
    }

    public function saveInventories()
    {
        return true;
    }

    public function doInventoryBefore()
    {
    }

    public function doInventoryAfter()
    {
    }

    public function doInventorySuccess()
    {
    }

    public function doInventoryFailed()
    {
    }

    public function doInventory()
    {
        $this->doInventoryBefore();

        \DB::transaction(function () {
            $saved = $this->saveInventories();

            if (!$saved) {
                $this->doInventoryFailed();
                return;
            }

            $this->doInventorySuccess();
            $this->saveInventoryLog();
        });

        $this->doInventoryAfter();
    }

    public function getInventoryOwner()
    {
        if ($this->inventoryOwner) {
            return $this->inventoryOwner;
        }

        if (!isset($this->inventoryable->user_id)) {
            throw new InventoryException(get_class($this->inventoryable) . " 没有找到user_id属性");
        }

        $this->inventoryOwner = $this->inventoryable->user;
        return $this->inventoryOwner;
    }

    public function getBulkWarehouseManager()
    {
        return $this->bulkWarehouseManager;
    }

    public function getInventoryable()
    {
        return $this->inventoryable;
    }

    /**
     * @return array
     */
    public function getExternalData(): array
    {
        return $this->externalData;
    }

    /**
     * @return int
     */
    public function getInventoryChangeCount(): int
    {
        return $this->inventoryChangeCount;
    }
}
