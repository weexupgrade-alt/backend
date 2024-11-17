<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::dropIfExists('bak_bulk_commodity_discard_records');
        Schema::dropIfExists('bak_bulk_commodity_discard_records');
        Schema::dropIfExists('bak_bulk_storage_histories');
        Schema::dropIfExists('bak_return_plan_entry_boxes');
        Schema::dropIfExists('bak_v2_warehouse_inventory_logs');
        Schema::dropIfExists('bak_v2_warehouse_storages');
        Schema::dropIfExists('bak_v2_warehouses_storage_box_commodities');
        Schema::dropIfExists('bak_v2_warehouses_storage_box_commodities_02');
        Schema::dropIfExists('bak_v2_warehouses_storage_boxes');
        Schema::dropIfExists('bak_v2_warehouses_storage_boxes_02');
        Schema::dropIfExists('bak_v2_warehouses_storage_boxes_03');
        Schema::dropIfExists('bak_v2_warehouses_storages_02');
        Schema::dropIfExists('bak_v2_warehouses_storages_03');
        Schema::dropIfExists('bak_v2_warehouses_storages_04');
        Schema::dropIfExists('bak_v2_warehouses_storages_05');
        Schema::dropIfExists('bak_v2_warehouses_storages_06');
        Schema::dropIfExists('bak_warehouses_commodities_areas');
        Schema::dropIfExists('temp_bulk_commodity_warehouses');
        Schema::dropIfExists('temp_warehouse_storage_task_logs');
        Schema::dropIfExists('temp_warehouse_storage_transfer_logs');
        Schema::dropIfExists('temp_warehouses_storage_commodities_backlogs');
        Schema::dropIfExists('temp_warehouses_storages');
        Schema::dropIfExists('tmp_commodities_intersect_bulk_commodities');
        Schema::dropIfExists('tmp_expanded_container_mapping');
        Schema::dropIfExists('tmp_fix_storage_box_item_box_id');
        Schema::dropIfExists('tmp_new_bulk_commodities');
        Schema::dropIfExists('tmp_new_bulk_warehouse_entries');
        Schema::dropIfExists('tmp_new_bulk_warehouse_entry_box_items');
        Schema::dropIfExists('tmp_new_bulk_warehouse_entry_boxes');
        Schema::dropIfExists('tmp_new_commodities');
        Schema::dropIfExists('tmp_new_warehouse_entries');
        Schema::dropIfExists('tmp_new_warehouse_entry_box_items');
        Schema::dropIfExists('tmp_new_warehouse_entry_boxes');
        Schema::dropIfExists('tmp_warehouse_entries_intersect_bulk');
        Schema::dropIfExists('tmp_warehouse_entry_box_item_intersect_bulk');
        Schema::dropIfExists('tmp_warehouse_entry_boxes_intersect_bulk');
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
};
