<?php

namespace App\Services\DataType;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\DirectWarehouseEntry;
use App\StorageBox;
use App\StorageHistory;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseInventoryLog;
use App\WarehousesPutCommodityBatch;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Support\Facades\Schema;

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
                // commodities
            case Commodity::class:
                // 新模型 对应 v2_warehouses_storage_boxes
            case StorageBox::class:
                //warehouse_entries
            case WarehouseEntry::class:
            case DirectWarehouseEntry::class:
                //warehouse_entry_boxes
            case WarehouseEntryBox::class:
                //warehouse_entry_box_items
            case WarehouseEntryBoxItem::class:
                //storage_histories
            case StorageHistory::class:
                //warehouses_put_commodity_batch
            case WarehousesPutStorageBatch::class:
                //warehouses_put_storage_batch
            case WarehousesPutCommodityBatch::class:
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
                // bulk_commodities
            case BulkCommodity::class:
                //bulk_warehouse_entries
            case BulkWarehouseEntry::class:
                //bulk_warehouse_entry_boxes
            case BulkWarehouseEntryBox::class:
                //bulk_warehouse_entry_box_items
            case BulkWarehouseEntryBoxItem::class:
                //bulk_storage_histories
            case BulkStorageHistory::class:
                //bulk_warehouses_put_commodity_batch
            case BulkWarehousesPutStorageBatch::class:
                //bulk_warehouses_put_storage_batch
            case BulkWarehousesPutCommodityBatch::class:
                return 'bulk_commodity';
            default:
                throw new \Exception('Scope 错误：未知的类：' . $modelClassName . ' 使用了 DataTypeScope');
        }
    }

    public static function createSelector($modelClassName)
    {
        $identification = self::selector($modelClassName);
        // 一些模型创建的标识需要时 common 类型的
//        if (in_array($modelClassName, [
//            Commodity::class,
//            BulkCommodity::class
//        ])) {
//            return 'common';
//        }
        return $identification;
    }

    /**
     * 获取多个模型旧表对应字段
     * @throws \Exception
     */
    public static function getMultipleModelOldTableFields($models)
    {
        $tables = collect([]);
        foreach ($models as $model) {
            // 获取多个表的旧表
            $tables->push(self::newOldTableMps($model)['old_table']);
        }
        // 获取所有字段列表
        return self::getMultipleTableFields($tables->toArray());
    }

    /**
     * 获取多个表的新表对应旧表的数据库字段
     * @param array $tables
     * @return array
     */
    public static function getMultipleTableFields(array $tables): array
    {
        $arr = [];
        foreach ($tables as $table) {
            $fields = collect(
                Schema::getColumnListing($table)
            )->map(function ($row) use ($table) {
                return self::newOldTableNameMaps()[$table] . '.' . $row;
            })->toArray();
            $arr = array_merge($arr, $fields);
        }
        return $arr;
    }

    /**
     * 新旧数据表对照表
     * @return string[]
     */
    public static function newOldTableNameMaps()
    {
        return [
            'v1_warehouses_storages' => 'v2_warehouses_storages',
            'v1_warehouses_storage_commodities' => 'v2_warehouses_storage_box_commodities',
            'v1_commodity_warehouses' => 'v2_commodity_warehouses',
            'v1_warehouse_inventory_logs' => 'v2_warehouse_inventory_logs',
            'v1_bulk_warehouse_storages' => 'v2_warehouses_storages',
            'v1_bulk_storage_boxes' => 'v2_warehouses_storage_boxes',
            'v1_bulk_storage_box_items' => 'v2_warehouses_storage_box_commodities',
            'v1_bulk_commodity_warehouses' => 'v2_commodity_warehouses',
            'v1_bulk_warehouse_inventory_logs' => 'v2_warehouse_inventory_logs',
        ];
    }

    /**
     * 根据模型，获取新旧表名称
     */
    public static function newOldTableMps($modelClassName)
    {
        switch ($modelClassName) {
            // warehouses_storages
            case WarehousesStorage::class:
                return [
                    'new_table' => 'v2_warehouses_storages',
                    'old_table' => 'v1_warehouses_storages',
                ];
            // warehouses_storage_commodities
            case WarehousesStorageCommodity::class:
                return [
                    'new_table' => 'v2_warehouses_storage_box_commodities',
                    'old_table' => 'v1_warehouses_storage_commodities',
                ];
            // commodity_warehouses
            case CommodityWarehouse::class:
                return [
                    'new_table' => 'v2_commodity_warehouses',
                    'old_table' => 'v1_commodity_warehouses',
                ];
            // warehouse_inventory_logs
            case WarehouseInventoryLog::class:
                return [
                    'new_table' => 'v2_warehouse_inventory_logs',
                    'old_table' => 'v1_warehouse_inventory_logs',
                ];
            // bulk_warehouse_storages
            case BulkWarehouseStorage::class:
                return [
                    'new_table' => 'v2_warehouses_storages',
                    'old_table' => 'v1_bulk_warehouse_storages',
                ];
            // bulk_storage_boxes
            case BulkStorageBox::class:
                return [
                    'new_table' => 'v2_warehouses_storage_boxes',
                    'old_table' => 'v1_bulk_storage_boxes',
                ];
            // bulk_storage_box_items
            case BulkStorageBoxItem::class:
                return [
                    'new_table' => 'v2_warehouses_storage_box_commodities',
                    'old_table' => 'v1_bulk_storage_box_items',
                ];
            // bulk_commodity_warehouses
            case BulkCommodityWarehouse::class:
                return [
                    'new_table' => 'v2_commodity_warehouses',
                    'old_table' => 'v1_bulk_commodity_warehouses',
                ];
            // bulk_warehouse_inventory_logs
            case BulkWarehouseInventoryLog::class:
                return [
                    'new_table' => 'v2_warehouse_inventory_logs',
                    'old_table' => 'v1_bulk_warehouse_inventory_logs',
                ];
            case Commodity::class:
                return [
                    'new_table' => 'v2_commodities',
                    'old_table' => 'v1_commodities',
                ];
            case BulkCommodity::class:
                return [
                    'new_table' => 'v2_commodities',
                    'old_table' => 'v1_bulk_commodities',
                ];
            default:
                throw new \Exception('OldNewTableMaps 错误：未知的类：' . $modelClassName . ' 使用了 OldNewTableMaps');
        }
    }
}
