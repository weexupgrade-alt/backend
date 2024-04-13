<?php

namespace App\Services\DataType;

use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\CommodityWarehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

class DataTypeSelector
{
    public static function selector($modelClassName)
    {
        switch ($modelClassName) {
            // warehouses_storages
            case WarehousesStorage::class:
                // warehouses_storage_commodities
            case WarehousesStorageCommodity::class:
                // commodity_warehouses
            case CommodityWarehouse::class:
                // warehouse_inventory_logs
            case WarehouseInventoryLog::class:
                return 'commodity';
            // bulk_warehouse_storages
            case BulkWarehouseStorage::class:
                // bulk_storage_boxes
            case BulkStorageBox::class:
                // bulk_storage_box_items
            case BulkStorageBoxItem::class:
                // bulk_commodity_warehouses
            case BulkCommodityWarehouse::class:
                // bulk_warehouse_inventory_logs
            case BulkWarehouseInventoryLog::class:
                return 'bulk_commodity';
            default:
                throw new \Exception('container', 'Scope 错误：未知的类：' . $modelClassName . ' 使用了 DataTypeScope');
        }
    }
}
