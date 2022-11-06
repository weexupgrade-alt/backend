<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\ModelLogCopy;
use Illuminate\Database\Eloquent\Model;

class ModelLogger extends LoggerBuilder
{

    protected BulkCommodity $bulkCommodity;
    protected string $event;
    protected array $meta;
    protected string $changeMethod;
    protected int $beforeQuantity;
    protected int $addQuantity;
    protected int $deduceQuantity;

    private Model $logModel;

    protected int $warehouseId;
    protected string $containerId;
    protected string $containers;
    protected string $remark;


    protected string $table = ModelLogCopy::class;

    public static function getInstance()
    {
        if (empty(self::$instance)) {
            self::$instance = new self();
            self::$instance->logModel = new (self::$instance->getTableName());
        }
        return self::$instance;
    }

    public function getTableName()
    {
        return ModelLogCopy::class;
    }

    /**
     * @return BulkCommodity
     */
    public function getBulkCommodity(): BulkCommodity
    {
        return $this->bulkCommodity;
    }

    /**
     * @param BulkCommodity $bulkCommodity
     */
    public function setBulkCommodity(BulkCommodity $bulkCommodity): void
    {
        $this->bulkCommodity = $bulkCommodity;
    }

    /**
     * @return string
     */
    public function getEvent(): string
    {
        return $this->event;
    }

    /**
     * @param string $event
     */
    public function setEvent(string $event): void
    {
        $this->event = $event;
    }

    /**
     * @return array
     */
    public function getMeta(): array
    {
        return $this->meta;
    }

    /**
     * @param array $meta
     */
    public function setMeta(array $meta): void
    {
        $this->meta = $meta;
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
    public function getWarehouseId(): int
    {
        return $this->warehouseId;
    }

    /**
     * @param int $warehouseId
     */
    public function setWarehouseId(int $warehouseId): void
    {
        $this->warehouseId = $warehouseId;
    }

    /**
     * @return string
     */
    public function getContainerId(): string
    {
        return $this->containerId;
    }

    /**
     * @return string
     */
    public function getContainers(): string
    {
        return $this->containers;
    }


    public function saveLog()
    {
        $this->setLogData([
            'commodity_id' => $this->bulkCommodity->id,
            'commodity_name' => $this->bulkCommodity->declareChineseName,
            'commodity_barcode' => $this->bulkCommodity->barCode,
            'user_id' => $this->bulkCommodity->user_id,
        ]);
        $this->setLogData([
            'event' => $this->getEvent(),
            'meta' => $this->getMeta(),
            'warehouse_id' => $this->getWarehouseId(),
            'change_method' => $this->getChangeMethod(),
            'before_quantity' => $this->getBeforeQuantity(),
            'add_quantity' => $this->getAddQuantity(),
            'deduce_quantity' => $this->getDeduceQuantity(),
            'after_quantity' => $this->getBeforeQuantity() + $this->getAddQuantity() - $this->getDeduceQuantity(),
            'container_id' => $this->getContainerId(),
            'container' => $this->getContainers(),
        ]);
        $this->logModel->create($this->getLogData());
        $this->clearLogData();
    }
}
