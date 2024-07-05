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
    protected $source;

    protected $userId;
    protected $warehouseId;
    protected $items;

    // 处理指定储位
    protected $containerId = null;

    // 处理指定 box
    protected $boxId = null;

    private $meta = [];
//    private $inventoryManager = null;

    public function __construct($tracking, $barcodes, $warehouseId, $source, $unExistBarcodes = [], $isTruck = false, $isTransport = false, $containerId = null, $boxId = null)
    {
        $this->tracking = $tracking;
        $this->source = $source;
        $this->warehouseId = $warehouseId;
        $this->isTransport = $isTransport;

        $this->storageType = $this->getStorageType($isTransport, $isTruck);

        $this->barcodes = collect($barcodes);
        $this->unExistBarcodes = collect($unExistBarcodes);
        $this->containerId = $containerId;
        $this->boxId = $boxId;

        $this->validate();

        $this->buildItems();
    }

    // 出库箱子 只包含一种产品*数量 无来源
    public static function outboundBuild($barcode, $warehouseId, $source = '', $isTransport = false, $containerId = null, $boxId = null)
    {
        $barcode = static::wrapBarcodes($barcode);
        return new static(null, $barcode, $warehouseId, $source, [], false, $isTransport, $containerId, $boxId);
    }

    // 上架箱子 只包含一种产品*数量 有来源
    public static function putAwayBuild($barcode, $warehouseId, $source, $tracking = null, $isTruck = false, $isTransport = false, $containerId = null)
    {
        $barcode = static::wrapBarcodes($barcode);
        return new static($tracking, $barcode, $warehouseId, $source, [], $isTruck, $isTransport, $containerId);
    }

    // 完整构建
    public static function build($barcodes, $warehouseId, $source, $tracking = null, $unExistBarcodes = [], $isTruck = false, $isTransport = false)
    {
        return new static($tracking, $barcodes, $warehouseId, $source, $unExistBarcodes, $isTruck, $isTransport);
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

    public static function supportStorageTypes()
    {
        return [
            // 普通批次
            BulkWarehouseStorage::TYPE_BOX,
            // 转运普通批次
            BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
            // 卡车批次
            BulkWarehouseStorage::TYPE_TRUCK,
            // 转运卡车批次
            BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK,
        ];
    }

    public static function shouldAlwaysAllocateNewContainer($type)
    {
        // 非转运；卡车批次；每次都分配一个新的储位
        return $type == BulkWarehouseStorage::TYPE_TRUCK;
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

    public function validate()
    {
        if ($this->storageType == BulkWarehouseStorage::TYPE_TRANSPORT_BOX && $this->storageType() == BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK) {
            if ($this->source != BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY) {
                // 只有头程上架有转运批次；非头程上架且为转运批次为非法条件
                throw new LogicException("Transport box/truck only avaliable for warehouse entry.");
            }
        }
    }

//    public function getInventoryManager($type)
//    {
//        if (!$this->inventoryManager) {
//            $this->inventoryManager = $this->inventoryTypesMap()[$type];
//        }
//        return $this->inventoryManager;
//    }

//    protected function inventoryTypesMap()
//    {
//        return [
//            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => new Services\Inventory\Manager\ReturnPlanEntryManager($this),
//            InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => new Services\Inventory\Manager\BulkWarehouseEntryManager($this),
//        ];
//    }

    public function setSource($source)
    {
        $supports = [
            BulkWarehouseStorage::SOURCE_FROM_COMMODITY,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY
        ];

        if (!in_array($source, $supports)) {
            throw new LogicException("Unknown bulk warehouse storage source.");
        }

        $this->source = $source;
    }

    public function setMeta($key, $value)
    {
        $this->meta[$key] = $value;
    }

    public function getStorageType($isTransport, $isTruck)
    {
        if ($isTruck) {
            return $isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK : BulkWarehouseStorage::TYPE_TRUCK;
        }

        return $isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_BOX : BulkWarehouseStorage::TYPE_BOX;
    }

    public function getMeta($key, $value = null)
    {
        if (!isset($this->meta[$key])) {
            $this->setMeta($key, $value);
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

    public function isTransport()
    {
        return $this->isTransport;
    }


    public function getContainerId()
    {
        return $this->containerId;
    }

    public function getBoxId()
    {
        return $this->boxId;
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
        } elseif ($this->source == BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY) {
            return $this->source . static::joinKey() . time();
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
