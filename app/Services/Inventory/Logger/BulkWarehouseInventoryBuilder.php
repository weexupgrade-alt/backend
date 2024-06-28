<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

class BulkWarehouseInventoryBuilder
{
    protected string $requestId;

    public $changedLog = [];

    public $changedStorages = [];

    protected $event;

    protected $method;
    protected $saveType;
    protected $changeType;
    protected $meta;
    protected Commodity|null $commodity = null;
    protected BulkWarehouseBox|null $box = null;
    protected BulkOutboundOrderDeliveryItem|null $item = null;

    protected $containerType = Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
    protected string $storageArea;
    protected WarehousesStorageCommodity|BulkStorageBoxItem $storageCommodity;
    protected $remark = '';
    protected int $addQuantity = 0;
    protected int $deduceQuantity = 0;
    protected $beforeMaxCount = 0;
    protected $afterMaxCount = 0;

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
     * @return string
     */
    public function getEvent()
    {
        return $this->event;
    }

    public function setEvent($event)
    {
        $this->event = $event;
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


    public function setWarehousesStorageCommodity(WarehousesStorageCommodity|BulkStorageBoxItem $storageCommodity)
    {
        $this->storageCommodity = $storageCommodity;
    }

    public function getAfterQuantity()
    {
        return $this->getBeforeQuantity() + $this->getAddQuantity() - $this->getDeduceQuantity();
    }

    /**
     * @param Commodity $commodity
     */
    public function setCommodity(Commodity $commodity): void
    {
        $this->commodity = $commodity;
    }

    /**
     * @return mixed
     */
    public function getCommodity()
    {
        return $this->commodity;
    }

    /**
     * getMeta
     * @return mixed
     */
    public function getMeta()
    {
        return $this->meta;
    }

    /**
     * setMeta
     * @param mixed $meta
     * @return void
     */
    public function setMeta($meta): void
    {
        $this->meta = $meta;
    }


    /**
     * @param BulkWarehouseBox $box
     */
    public function setBox(BulkWarehouseBox $box): void
    {
        $this->box = $box;
    }

    /**
     * @return mixed
     */
    public function getBox()
    {
        return $this->box;
    }

    /**
     * @return mixed
     */
    public function getItem()
    {
        return $this->item;
    }

    /**
     * @param BulkOutboundOrderDeliveryItem $item
     */
    public function setItem(BulkOutboundOrderDeliveryItem $item): void
    {
        $this->item = $item;
    }

    /**
     * @var array
     * 需要检查的字段，以及新旧表的对应关系
     * 新表字段 => 旧表字段
     */
    public $checkColumnNewVsOld = [
        'event' => 'event',
        'warehouse_id' => 'warehouse_id',
        'change_method' => 'change_method',
        'add_quantity' => 'add_quantity',
        'deduce_quantity' => 'deduce_quantity',
        'before_quantity' => 'before_quantity',
        'after_quantity' => 'after_quantity',
        'commodity_id' => 'commodity_id',
        'commodity_name' => 'commodity_name',
        'commodity_barcode' => 'commodity_barcode',
        'container_id' => 'container_id',
        'container' => 'container',
        'user_id' => 'user_id',
    ];

    public array $oldLog = [];

    /**
     * @var bool 配置是否写入旧表
     */
    public bool $saveToOld = false;

    public function __construct($saveType, $changeMethod, $changeType = null, $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE)
    {
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
        $this->method = $changeMethod;
        $this->changeType = $changeType;
        $this->event = $event;
        $this->saveType = $saveType;
    }

    /**
     * @return array
     */
    public function getChangedLog(): array
    {
        return $this->changedLog;
    }

    /**
     * @param BulkWarehouseInventoryLogger $changedLog
     */
    public function setChangedLog(BulkWarehouseInventoryLogger $changedLog): void
    {
        $this->changedLog[] = $changedLog;
    }

    /**
     * @return array
     */
    public function getOldLog(): array
    {
        return $this->oldLog;
    }

    /**
     * @param  array $oldLog
     * @return void
     */
    public function setOldLog(array $oldLog): void
    {
        $this->oldLog[] = $oldLog;
    }

    /**
     * @return array
     */
    public function getChangedStorages(): array
    {
        return $this->changedStorages;
    }

    /**
     * @param array $changedStorages
     */
    public function setChangedStorages(array $changedStorages): void
    {
        $this->changedStorages = $changedStorages;
    }

    public function checkAndSaveOld(BulkWarehouseInventoryLog $new, array $old, BulkCommodity|BulkWarehouseStorage $logable)
    {
        if (!$this->saveToOld) {
            return;
        }
        foreach ($this->checkColumnNewVsOld as $column) {
            Helper::writeLog('warehouses-new-old-log-check', 'new:' . json_encode($new->getAttributes()) . 'old:' . json_encode($old));
            if (isset($new->{$column}) && $new->{$column} != $old[$column]) {
                throw new LogicException('旧表和新表的数据不一致');
            }
        }
        $logable->logs()->save(
            ModelLog::build($old)
        );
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
            'data_type' => 'bulk_commodity',
            'event' => $this->getEvent(),
        ];
    }
}
