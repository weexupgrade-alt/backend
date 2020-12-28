<?php

namespace App;

use App\Exceptions\LogicException;

class BulkWarehouseBox
{
    protected $tracking;
    protected $barcodes;
    protected $unExistBarcodes;
    protected $storageType;
    protected $isTransport;
    protected $forceContainerCount; // 强制限制该头程最多可分配的储位数
    protected $source;

    protected $userId;
    protected $warehouseId;
    protected $items;

    private $meta = [];
    private $inventoryManager = null;

    public function __construct($tracking, $barcodes, $warehouseId, $source, $unExistBarcodes = [], $isTruck = false, $forceContainerCount = null, $isTransport = false)
    {
        $this->tracking = $tracking;
        $this->source = $source;
        $this->warehouseId = $warehouseId;
        $this->isTransport = $isTransport;
        $this->barcodes = collect($barcodes);
        $this->unExistBarcodes = collect($unExistBarcodes);

        if ($isTruck) {
            $this->forceContainerCount = $forceContainerCount;
            $this->storageType = $isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK : BulkWarehouseStorage::TYPE_TRUCK;
        } else {
            $this->storageType = $isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_BOX : BulkWarehouseStorage::TYPE_BOX;
        }

        $this->buildItems();
    }

    // 出库箱子 只包含一种产品*数量 无来源
    public static function outboundBuild($barcode, $warehouseId, $isTransport = false)
    {
        $barcode = static::wrapBarcodes($barcode);
        return new static(null, $barcode, $warehouseId, '', [], false, null, $isTransport);
    }

    // 上架箱子 只包含一种产品*数量 有来源
    public static function putAwayBuild($barcode, $warehouseId, $source, $tracking = null, $isTruck = false, $forceContainerCount = null, $isTransport = false)
    {
        $barcode = static::wrapBarcodes($barcode);
        return new static($tracking, $barcode, $warehouseId, $source, [], $isTruck, $forceContainerCount, $isTransport);
    }

    // 完整构建
    public static function build($barcodes, $warehouseId, $source, $tracking = null, $unExistBarcodes = [], $isTruck = false, $forceContainerCount = null, $isTransport = false)
    {
        return new static($tracking, $barcodes, $warehouseId, $source, $unExistBarcodes, $isTruck, $forceContainerCount, $isTransport);
    }

    public static function wrapBarcodes($barcode)
    {
        if (!is_array($barcode)) {
            throw new LogicException("非法的Barcodes数组");
        }

        // 唯一条码, 封装为条码数组
        if ((isset($barcode['barcode']) || isset($barcode['commodity']))) {
            return [$barcode];
        }

        return $barcode;
    }

    public static function joinKey()
    {
        return '-';
    }

    protected function buildItems()
    {
        $res = [];

        foreach ($this->barcodes as $barcode) {
            // 传commodity则直接使用该commodity
            // 传barcode则根据当前归属仓库查询产品
            if (!isset($barcode['commodity'])) {
                $barcode['commodity'] = BulkCommodity::query()
                    ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
                    ->where('barCode', $barcode['barcode'])
                    ->first();
            }

            $this->userId = $this->userId ?? $barcode['commodity']->user_id;

            $res[] = [
                'commodity' => $barcode['commodity'],
                'commodity_id' => $barcode['commodity']->id,
                'count' => $barcode['count'],
            ];
        }

        $this->items = $res;
    }

    public function getInventoryManager($type)
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = $this->inventoryTypesMap()[$type];
        }
        return $this->inventoryManager;
    }

    protected function inventoryTypesMap()
    {
        return [
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => new Services\Inventory\Manager\ReturnPlanEntryManager($this),
            InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => new Services\Inventory\Manager\BulkWarehouseEntryManager($this),
        ];
    }

    public function setMeta($key, $value)
    {
        $this->meta[$key] = $value;
    }

    public function getMeta($key, $value = null)
    {
        if (!isset($this->meta[$key])) {
            $this->meta[$key] = $value;
        }

        return $this->meta[$key];
    }

    public function totalItems()
    {
        return $this->barcodes->merge($this->unExistBarcodes)->sortByDesc('count');
    }

    public function items()
    {
        return $this->items;
    }

    public function forceContainerCount()
    {
        return $this->forceContainerCount;
    }

    public function isTransport()
    {
        return $this->isTransport;
    }

    public function trackingNumber()
    {
        if ($this->tracking) {
            return $this->tracking;
        }

        if ($this->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY) {
            return $this->source . static::joinKey() . time();
        } elseif ($this->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY) {
            $entryId = $this->getMeta("entryId");
            if (!$entryId) {
                throw new LogicException("非法的头程ID, BulkWarehouseBox构造失败");
            }
            return $this->source . static::joinKey() . $entryId;
        }

        throw new LogicException("BulkWarehouseBox获取Tracking Number失败");
    }

    public function userId()
    {
        return $this->userId;
    }

    public function warehouseId()
    {
        return $this->warehouseId;
    }

    public function storageType()
    {
        return $this->storageType;
    }

    public function sourceFrom()
    {
        return $this->source;
    }
}
