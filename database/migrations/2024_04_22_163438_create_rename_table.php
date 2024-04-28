<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('warehouses_storages') && !Schema::hasTable('v1_warehouses_storages')) {
            DB::statement("ALTER TABLE warehouses_storages RENAME TO v1_warehouses_storages");
        }
        if (Schema::hasTable('bulk_warehouse_storages') && !Schema::hasTable('v1_bulk_warehouse_storages')) {
            DB::statement("ALTER TABLE bulk_warehouse_storages RENAME TO v1_bulk_warehouse_storages");
        }
        if (Schema::hasTable('bulk_storage_boxes') && !Schema::hasTable('v1_bulk_storage_boxes')) {
            DB::statement("ALTER TABLE bulk_storage_boxes RENAME TO v1_bulk_storage_boxes");
        }
        if (Schema::hasTable('bulk_storage_box_items') && !Schema::hasTable('v1_bulk_storage_box_items')) {
            DB::statement("ALTER TABLE bulk_storage_box_items RENAME TO v1_bulk_storage_box_items");
        }
        if (Schema::hasTable('warehouses_storage_commodities') && !Schema::hasTable('v1_warehouses_storage_commodities')) {
            DB::statement("ALTER TABLE warehouses_storage_commodities RENAME TO v1_warehouses_storage_commodities");
        }
        if (Schema::hasTable('bulk_commodity_warehouses') && !Schema::hasTable('v1_bulk_commodity_warehouses')) {
            DB::statement("ALTER TABLE bulk_commodity_warehouses RENAME TO v1_bulk_commodity_warehouses");
        }
        if (Schema::hasTable('commodity_warehouses') && !Schema::hasTable('v1_commodity_warehouses')) {
            DB::statement("ALTER TABLE commodity_warehouses RENAME TO v1_commodity_warehouses");
        }
        if (Schema::hasTable('bulk_warehouse_inventory_logs') && !Schema::hasTable('v1_bulk_warehouse_inventory_logs')) {
            DB::statement("ALTER TABLE bulk_warehouse_inventory_logs RENAME TO v1_bulk_warehouse_inventory_logs");
        }
        if (Schema::hasTable('warehouse_inventory_logs') && !Schema::hasTable('v1_warehouse_inventory_logs')) {
            DB::statement("ALTER TABLE warehouse_inventory_logs RENAME TO v1_warehouse_inventory_logs");
        }
        if (Schema::hasTable('commodities') && !Schema::hasTable('v1_commodities')) {
            DB::statement("ALTER TABLE commodities RENAME TO v1_commodities");
        }
        if (Schema::hasTable('bulk_commodities') && !Schema::hasTable('v1_bulk_commodities')) {
            DB::statement("ALTER TABLE bulk_commodities RENAME TO v1_bulk_commodities");
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('v1_warehouses_storages') && !Schema::hasTable('warehouses_storages')) {
            DB::statement("ALTER TABLE v1_warehouses_storages RENAME TO warehouses_storages");
        }
        if (Schema::hasTable('v1_bulk_warehouse_storages') && !Schema::hasTable('bulk_warehouse_storages')) {
            DB::statement("ALTER TABLE v1_bulk_warehouse_storages RENAME TO bulk_warehouse_storages");
        }
        if (Schema::hasTable('v1_bulk_storage_boxes') && !Schema::hasTable('bulk_storage_boxes')) {
            DB::statement("ALTER TABLE v1_bulk_storage_boxes RENAME TO bulk_storage_boxes");
        }
        if (Schema::hasTable('v1_bulk_storage_box_items') && !Schema::hasTable('bulk_storage_box_items')) {
            DB::statement("ALTER TABLE v1_bulk_storage_box_items RENAME TO bulk_storage_box_items");
        }
        if (Schema::hasTable('v1_warehouses_storage_commodities') && !Schema::hasTable('warehouses_storage_commodities')) {
            DB::statement("ALTER TABLE v1_warehouses_storage_commodities RENAME TO warehouses_storage_commodities");
        }
        if (Schema::hasTable('v1_bulk_commodity_warehouses') && !Schema::hasTable('bulk_commodity_warehouses')) {
            DB::statement("ALTER TABLE v1_bulk_commodity_warehouses RENAME TO bulk_commodity_warehouses");
        }
        if (Schema::hasTable('v1_commodity_warehouses') && !Schema::hasTable('commodity_warehouses')) {
            DB::statement("ALTER TABLE v1_commodity_warehouses RENAME TO commodity_warehouses");
        }
        if (Schema::hasTable('v1_bulk_warehouse_inventory_logs') && !Schema::hasTable('bulk_warehouse_inventory_logs')) {
            DB::statement("ALTER TABLE v1_bulk_warehouse_inventory_logs RENAME TO bulk_warehouse_inventory_logs");
        }
        if (Schema::hasTable('v1_warehouse_inventory_logs') && !Schema::hasTable('warehouse_inventory_logs')) {
            DB::statement("ALTER TABLE v1_warehouse_inventory_logs RENAME TO warehouse_inventory_logs");
        }
        if (Schema::hasTable('v1_commodities') && !Schema::hasTable('commodities')) {
            DB::statement("ALTER TABLE v1_commodities RENAME TO commodities");
        }
        if (Schema::hasTable('v1_bulk_commodities') && !Schema::hasTable('bulk_commodities')) {
            DB::statement("ALTER TABLE v1_bulk_commodities RENAME TO bulk_commodities");
        }
    }
};
