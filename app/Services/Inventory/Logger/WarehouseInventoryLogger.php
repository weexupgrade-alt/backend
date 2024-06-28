<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseStorage;
use App\Helper;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;

class WarehouseInventoryLogger extends Logger
{
    public Model $logModel;
    protected string $table = WarehouseInventoryLog::class;

    protected string $changeMethod;
    protected int $beforeQuantity;
    protected int $addQuantity = 0;
    protected int $deduceQuantity = 0;
    protected string $storageArea;
    protected WarehousesStorageCommodity $storageCommodity;

    protected $remark = '';
    protected $containerType = Warehouse::CONTAINER_AREA_TYPE_DEFAULT;

    protected $beforeMaxCount = 0;
    protected $afterMaxCount = 0;

    protected $event;

    // 储位模型
    protected $container;

    public function setContainer(WarehousesStorage|BulkWarehouseStorage $container): void
    {
        $this->container = $container;
    }

    public function getContainer()
    {
        return $this->container;
    }

    public function setEvent(string $event): void
    {
        $this->event = $event;
    }

    public function getEvent()
    {
        return $this->event;
    }

    public function setStorageArea(string $storageArea): void
    {
        $this->storageArea = $storageArea;
    }

    public function getStorageArea(): string
    {
        return $this->storageArea;
    }

    public function setContainerType(string $containerType): void
    {
        $this->containerType = $containerType;
    }

    public function getContainerType(): string
    {
        return $this->containerType;
    }

    public function setBeforeMaxCount(int $beforeMaxCount): void
    {
        $this->beforeMaxCount = $beforeMaxCount;
    }

    public function getBeforeMaxCount(): int
    {
        return $this->beforeMaxCount;
    }

    public function setAfterMaxCount(int $afterMaxCount): void
    {
        $this->afterMaxCount = $afterMaxCount;
    }

    public function getAfterMaxCount(): int
    {
        return $this->afterMaxCount;
    }
    /**
     * @return string
     */
    public function getChangeMethod(): string
    {
        return $this->changeMethod;
    }

    /**
     * @param string $changeMethod
     */
    public function setChangeMethod(string $changeMethod): void
    {
        $this->changeMethod = $changeMethod;
    }

    /**
     * @return int
     */
    public function getBeforeQuantity(): int
    {
        return $this->beforeQuantity;
    }

    /**
     * @param int $beforeQuantity
     */
    public function setBeforeQuantity(int $beforeQuantity): void
    {
        $this->beforeQuantity = $beforeQuantity;
    }


    /**
     * @return string
     */
    public function getRemark()
    {
        return $this->remark;
    }

    /**
     * @param string $remark
     */
    public function setRemark($remark): void
    {
        $this->remark = $remark;
    }


    /**
     * @return int
     */
    public function getAddQuantity(): int
    {
        return $this->addQuantity;
    }

    /**
     * @param int $addQuantity
     */
    public function setAddQuantity(int $addQuantity): void
    {
        $this->addQuantity = $addQuantity;
    }

    /**
     * @return int
     */
    public function getDeduceQuantity(): int
    {
        return $this->deduceQuantity;
    }

    /**
     * @param int $deduceQuantity
     */
    public function setDeduceQuantity(int $deduceQuantity): void
    {
        $this->deduceQuantity = $deduceQuantity;
    }


    public function setWarehousesStorageCommodity(WarehousesStorageCommodity $storageCommodity)
    {
        $this->storageCommodity = $storageCommodity;
    }

    public function getAfterQuantity()
    {
        return $this->getBeforeQuantity() + $this->getAddQuantity() - $this->getDeduceQuantity();
    }

    public function buildLog()
    {
        return [
            'storage_area' => $this->getStorageArea(),
            'container_type' => $this->getContainerType(),
            'container_id' => $this->getContainer()->id,
            'container' => $this->getContainer()->container_id,
            'commodity_id' => $this->storageCommodity->commodity_id,
            'user_id' => $this->storageCommodity->user_id,
            'warehouse_id' => $this->storageCommodity->warehouse_id,
            'change_method' => $this->getChangeMethod(),
            'before_quantity' => $this->getBeforeQuantity(),
            'after_quantity' => $this->getAfterQuantity(),
            'add_quantity' => $this->getAddQuantity(),
            'deduce_quantity' => $this->getDeduceQuantity(),
            'remark' => $this->getRemark(),
            'total_quantity' => $this->getAfterQuantity(),
            'before_maxcount' => $this->getBeforeMaxCount(),
            'after_maxcount' => $this->getAfterMaxCount(),
            'data_type' => 'commodity',
            'event' => $this->getEvent(),
        ];
    }
}
