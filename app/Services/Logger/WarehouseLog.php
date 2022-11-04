<?php

namespace App\Services\Logger;

use App\Helper;
use App\InventoryLogCopy;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;

class WarehouseLog extends InventoryLogAbstract
{

    public static self $instance;

    public Model $logModel;

    public function __construct()
    {
        $this->init();
    }

    public static function getInstance()
    {
        if (empty(self::$instance)) {
            self::$instance = new self();
            self::$instance->logModel = new InventoryLogCopy();
        }
        return self::$instance;
    }

    public string $changeMethod;

    public int $beforeQuantity;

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
     * @return int
     */
    public function getAfterQuantity(): int
    {
        return $this->afterQuantity;
    }

    /**
     * @param int $afterQuantity
     */
    public function setAfterQuantity(int $afterQuantity): void
    {
        $this->afterQuantity = $afterQuantity;
    }

    /**
     * @return int
     */
    public function getCurrentDeduceCount(): int
    {
        return $this->currentDeduceCount;
    }

    /**
     * @param int $currentDeduceCount
     */
    public function setCurrentDeduceCount(int $currentDeduceCount): void
    {
        $this->currentDeduceCount = $currentDeduceCount;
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

    public int $afterQuantity;
    public int $currentDeduceCount;
    public string $remark;

    private WarehousesStorageCommodity $storageCommodity;


    public function setWarehousesStorageCommodity(WarehousesStorageCommodity $storageCommodity)
    {
        $this->storageCommodity = $storageCommodity;
    }

    public function savePutAwayLog()
    {
        $this->setLogData([
            'storage_area' => $this->storageCommodity->id,
            'containerId' => $this->storageCommodity->container_id,
            'commodityId' => $this->storageCommodity->commodity_id,
            'user_id' => $this->storageCommodity->user_id,
            'warehouse_id' => $this->storageCommodity->warehouse_id,
        ]);
        $this->setLogData([
            'changeMethod' => $this->changeMethod,
            'beforeQuantity' => $this->getBeforeQuantity(),
            'afterQuantity' => $this->getAfterQuantity(),
            'addQuantity' => 0,
            'deduceQuantity' => $this->currentDeduceCount,
            'remark' => $this->getRemark(),
            'total_quantity' => $this->afterQuantity
        ]);
        Helper::writeLog('debug',$this->logData);
        $this->logModel->create($this->logData);
    }


    public function __clone(): void
    {
    }
}
