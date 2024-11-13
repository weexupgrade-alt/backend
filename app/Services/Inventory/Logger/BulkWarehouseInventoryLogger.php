<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Helper;
use App\Services\SnowflakeService;

/**
 * @deprecated 大宗小包合并进行废弃大宗所有出入库文件。统一使用小包库日志记录类
 */
class BulkWarehouseInventoryLogger
{
    protected string $requestId;

    public function __construct()
    {
        Helper::deprecatedLog('BulkWarehouseInventoryLogger');
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
    }

    protected BulkCommodity $bulkCommodity;

    protected string $event;
    protected array $meta;
    protected string $changeMethod;
    protected int $beforeQuantity;
    protected int $addQuantity = 0;
    protected int $deduceQuantity = 0;
    protected int $warehouseId;
    protected string $containerId;
    protected string $containers;
    protected ?string $entryId = null;
    protected ?string $entryNo = null;

    protected ?string $remark;


    protected string $table = BulkWarehouseInventoryLog::class;


    public function getTableName()
    {
        return BulkWarehouseInventoryLog::class;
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
    public function getEvent()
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
     * @param  $remark
     */
    public function setRemark($remark): void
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

    /**
     * @param string $containerId
     */
    public function setContainerId(string $containerId): void
    {
        $this->containerId = $containerId;
    }

    /**
     * @param string $containers
     */
    public function setContainers(string $containers): void
    {
        $this->containers = $containers;
    }

    /**
     * @return string|null
     */
    public function getEntryId(): ?string
    {
        return $this->entryId;
    }

    /**
     * @param string $entryId
     */
    public function setEntryId(string $entryId): void
    {
        $this->entryId = $entryId;
    }

    /**
     * @return string|null
     */
    public function getEntryNo(): ?string
    {
        return $this->entryNo;
    }

    /**
     * @param string $entryNo
     */
    public function setEntryNo(string $entryNo): void
    {
        $this->entryNo = $entryNo;
    }

    public function getAfterQuantity()
    {
        return $this->getBeforeQuantity() + $this->getAddQuantity() - $this->getDeduceQuantity();
    }


    public function buildLog()
    {
        return [
            'commodity_id' => $this->bulkCommodity->id,
            'commodity_name' => $this->bulkCommodity->declareChineseName,
            'commodity_barcode' => $this->bulkCommodity->barCode,
            'user_id' => $this->bulkCommodity->user_id,
            'event' => $this->getEvent(),
            'meta' => $this->getMeta(),
            'warehouse_id' => $this->getWarehouseId(),
            'change_method' => $this->getChangeMethod(),
            'before_quantity' => $this->getBeforeQuantity(),
            'add_quantity' => $this->getAddQuantity(),
            'deduce_quantity' => $this->getDeduceQuantity(),
            'after_quantity' => $this->getAfterQuantity(),
            'container_id' => $this->getContainerId(),
            'container' => $this->getContainers(),
            'entry_id' => $this->getEntryId(),
            'entry_no' => $this->getEntryNo(),
            'request_id' => $this->requestId,
            'data_type' => 'bulk_commodity',
        ];
    }
}
