<?php

namespace App\Services\Inventory\Logger;

use App\Helper;
use App\InventoryLogCopy;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;

class InventoryLogger extends Logger
{

    protected Model $logModel;

    protected string $table = InventoryLogCopy::class;

    protected string $changeMethod;
    protected int $beforeQuantity;
    protected int $addQuantity = 0;
    protected int $deduceQuantity = 0;
    protected WarehousesStorageCommodity $storageCommodity;

    protected string $remark = '';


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
    public function getRemark(): string
    {
        return $this->remark;
    }

    /**
     * @param string $remark
     */
    public function setRemark(string $remark): void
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
            'storage_area' => $this->storageCommodity->id,
            'containerId' => $this->storageCommodity->container_id,
            'commodityId' => $this->storageCommodity->commodity_id,
            'user_id' => $this->storageCommodity->user_id,
            'warehouse_id' => $this->storageCommodity->warehouse_id,

            'changeMethod' => $this->getChangeMethod(),
            'beforeQuantity' => $this->getBeforeQuantity(),
            'afterQuantity' => $this->getAfterQuantity(),
            'addQuantity' => $this->getAddQuantity(),
            'deduceQuantity' => $this->getDeduceQuantity(),
            'remark' => $this->getRemark(),
            'total_quantity' => $this->getAfterQuantity()
        ];
    }

}
