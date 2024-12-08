<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Clean5ChangeTableNameNoUsed extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('addresses', 'v1_addresses');
        Schema::rename('bulk_packing_materials', 'v1_bulk_packing_materials');
        Schema::rename('bulk_commodity_discard_records', 'v1_bulk_commodity_discard_records');
        Schema::rename('bulk_commodity_discards', 'v1_bulk_commodity_discards');
        Schema::rename('inventory_checks', 'v1_inventory_checks');
        Schema::rename('mws_accounts', 'v1_mws_accounts');
        Schema::rename('timing_tasks', 'v1_timing_tasks');
        Schema::rename('warehouse_storage_rakes', 'v1_warehouse_storage_rakes');
        Schema::rename('warehouse_storage_stacks', 'v1_warehouse_storage_stacks');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::rename('v1_addresses', 'addresses');
        Schema::rename('v1_bulk_packing_materials', 'bulk_packing_materials');
        Schema::rename('v1_bulk_commodity_discard_records', 'bulk_commodity_discard_records');
        Schema::rename('v1_bulk_commodity_discards', 'bulk_commodity_discards');
        Schema::rename('v1_inventory_checks', 'inventory_checks');
        Schema::rename('v1_mws_accounts', 'mws_accounts');
        Schema::rename('v1_timing_tasks', 'timing_tasks');
        Schema::rename('v1_warehouse_storage_rakes', 'warehouse_storage_rakes');
        Schema::rename('v1_warehouse_storage_stacks', 'warehouse_storage_stacks');
    }
}
