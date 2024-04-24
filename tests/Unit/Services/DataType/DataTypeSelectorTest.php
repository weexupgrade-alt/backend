<?php

namespace DataType;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Services\DataType\DataTypeSelector;
use App\User;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Tests\Unit\UnitTestCase;

class DataTypeSelectorTest extends UnitTestCase
{
    /**
     * @group data-type-selector
     */
    public function testDataTypeSelector()
    {
        $result = DataTypeSelector::selector(WarehousesStorage::class);
        $this->assertEquals('commodity', $result);
        $result = DataTypeSelector::selector(WarehousesStorageCommodity::class);
        $this->assertEquals('commodity', $result);
        $result = DataTypeSelector::selector(CommodityWarehouse::class);
        $this->assertEquals('commodity', $result);
        $result = DataTypeSelector::selector(WarehouseInventoryLog::class);
        $this->assertEquals('commodity', $result);
        $result = DataTypeSelector::selector(Commodity::class);
        $this->assertEquals('commodity', $result);
        $result = DataTypeSelector::selector(BulkWarehouseStorage::class);
        $this->assertEquals('bulk_commodity', $result);
        $result = DataTypeSelector::selector(BulkStorageBox::class);
        $this->assertEquals('bulk_commodity', $result);
        $result = DataTypeSelector::selector(BulkStorageBoxItem::class);
        $this->assertEquals('bulk_commodity', $result);
        $result = DataTypeSelector::selector(BulkCommodityWarehouse::class);
        $this->assertEquals('bulk_commodity', $result);
        $result = DataTypeSelector::selector(BulkWarehouseInventoryLog::class);
        $this->assertEquals('bulk_commodity', $result);
        $result = DataTypeSelector::selector(BulkCommodity::class);
        $this->assertEquals('bulk_commodity', $result);

        try {
            DataTypeSelector::selector(User::class);
        } catch (\Exception $e) {
            $this->assertEquals('Scope 错误：未知的类：App\User 使用了 DataTypeScope', $e->getMessage());
        }
    }

    /**
     * @group data-type-new-old-table-maps
     */
    public function testDataTypeNewOldTableMaps()
    {
        $result = DataTypeSelector::newOldTableMps(WarehousesStorage::class);
        $this->assertEquals('v2_warehouses_storages', $result['new_table']);
        $this->assertEquals('v1_warehouses_storages', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(WarehousesStorageCommodity::class);
        $this->assertEquals('v2_warehouses_storage_box_commodities', $result['new_table']);
        $this->assertEquals('v1_warehouses_storage_commodities', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(CommodityWarehouse::class);
        $this->assertEquals('v2_commodity_warehouses', $result['new_table']);
        $this->assertEquals('v1_commodity_warehouses', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(WarehouseInventoryLog::class);
        $this->assertEquals('v2_warehouse_inventory_logs', $result['new_table']);
        $this->assertEquals('v1_warehouse_inventory_logs', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkWarehouseStorage::class);
        $this->assertEquals('v2_warehouses_storages', $result['new_table']);
        $this->assertEquals('v1_bulk_warehouse_storages', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkStorageBox::class);
        $this->assertEquals('v2_warehouses_storage_boxes', $result['new_table']);
        $this->assertEquals('v1_bulk_storage_boxes', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkStorageBoxItem::class);
        $this->assertEquals('v2_warehouses_storage_box_commodities', $result['new_table']);
        $this->assertEquals('v1_bulk_storage_box_items', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkCommodityWarehouse::class);
        $this->assertEquals('v2_commodity_warehouses', $result['new_table']);
        $this->assertEquals('v1_bulk_commodity_warehouses', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkWarehouseInventoryLog::class);
        $this->assertEquals('v2_warehouse_inventory_logs', $result['new_table']);
        $this->assertEquals('v1_bulk_warehouse_inventory_logs', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(Commodity::class);
        $this->assertEquals('v2_commodities', $result['new_table']);
        $this->assertEquals('v1_commodities', $result['old_table']);

        $result = DataTypeSelector::newOldTableMps(BulkCommodity::class);
        $this->assertEquals('v2_commodities', $result['new_table']);
        $this->assertEquals('v1_bulk_commodities', $result['old_table']);

        try {
            DataTypeSelector::newOldTableMps(User::class);
        } catch (\Exception $e) {
            $this->assertEquals('OldNewTableMaps 错误：未知的类：App\User 使用了 OldNewTableMaps', $e->getMessage());
        }
    }
}
