<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class CleanV1PrefixSomeTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists("v1_bulk_commodities");
        Schema::dropIfExists("v1_bulk_commodity_warehouses");
        Schema::dropIfExists("v1_bulk_storage_box_items");
        Schema::dropIfExists("v1_bulk_storage_boxes");
        Schema::dropIfExists("v1_bulk_storage_histories");
        Schema::dropIfExists("v1_bulk_warehouse_entries");
        Schema::dropIfExists("v1_bulk_warehouse_entry_box_items");
        Schema::dropIfExists("v1_bulk_warehouse_entry_boxes");
        Schema::dropIfExists("v1_bulk_warehouse_inventory_logs");
        Schema::dropIfExists("v1_bulk_warehouse_storages");
        Schema::dropIfExists("v1_bulk_warehouses_put_commodity_batch");
        Schema::dropIfExists("v1_bulk_warehouses_put_storage_batch");
        Schema::dropIfExists("v1_commodities");
        Schema::dropIfExists("v1_commodity_warehouses");
        Schema::dropIfExists("v1_storage_histories");
        Schema::dropIfExists("v1_warehouse_entries");
        Schema::dropIfExists("v1_warehouse_entry_box_items");
        Schema::dropIfExists("v1_warehouse_entry_boxes");
        Schema::dropIfExists("v1_warehouse_inventory_logs");
        Schema::dropIfExists("v1_warehouses_put_commodity_batch");
        Schema::dropIfExists("v1_warehouses_put_storage_batch");
        Schema::dropIfExists("v1_warehouses_storage_commodities");
        Schema::dropIfExists("v1_warehouses_storages");

    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
