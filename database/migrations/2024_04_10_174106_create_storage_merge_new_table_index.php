<?php
// phpcs:ignoreFile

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
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->index(['container_id', 'storage_area']);
            $table->index(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['data_type', 'numeric_container_id', 'type', 'source']);
            $table->index('warehouse_id');
            $table->index(['commodity_id', 'warehouse_id']);
            $table->index('user_id');
        });
        Schema::table('v2_warehouses_storage_boxes', function (Blueprint $table) {
            $table->index('container_id');
            $table->index(['data_type', 'tracking_no']);
        });
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->index(['container_id', 'storage_area']);
            $table->index(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['data_type', 'source_id', 'box_id', 'storage_batch_id']);
            $table->index('warehouse_id');
            $table->index(['commodity_id', 'commodity_type', 'warehouse_id']);
            $table->index('user_id');
            $table->index('created_at');
        });
        Schema::table('v2_commodity_warehouses', function (Blueprint $table) {
            $table->index(['deleted_at', 'warehouse_id']);
            $table->index('warehouse_id');
            $table->index(['data_type', 'warehouse_id']);
            $table->index('commodity_id');
        });
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->index('commodity_id');
            $table->index(['created_at', 'data_type']);
            $table->index(['updated_at', 'data_type']);
            $table->index('user_id');
            $table->index(['data_type', 'event']);
            $table->index('meta', 'v2_warehouse_inventory_logs_meta_index', 'gin');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->dropIndex(['container_id', 'storage_area']);
            $table->dropIndex(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->dropIndex(['data_type', 'numeric_container_id', 'type', 'source']);
            $table->dropIndex(['warehouse_id']);
            $table->dropIndex(['commodity_id', 'warehouse_id']);
            $table->dropIndex(['user_id']);
        });
        Schema::table('v2_warehouses_storage_boxes', function (Blueprint $table) {
            $table->dropIndex(['container_id']);
            $table->dropIndex(['data_type', 'tracking_no']);
        });
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->dropIndex(['container_id', 'storage_area']);
            $table->dropIndex(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->dropIndex(['data_type', 'source_id', 'box_id', 'storage_batch_id']);
            $table->dropIndex(['warehouse_id']);
            $table->dropIndex(['commodity_id', 'commodity_type', 'warehouse_id']);
            $table->dropIndex(['user_id']);
            $table->dropIndex(['created_at']);
        });
        Schema::table('v2_commodity_warehouses', function (Blueprint $table) {
            $table->dropIndex(['deleted_at', 'warehouse_id']);
            $table->dropIndex(['warehouse_id']);
            $table->dropIndex(['data_type', 'warehouse_id']);
            $table->dropIndex(['commodity_id']);
        });
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
            $table->dropIndex(['created_at', 'data_type']);
            $table->dropIndex(['updated_at', 'data_type']);
            $table->dropIndex(['user_id']);
            $table->dropIndex(['data_type', 'event']);
            $table->dropIndex('v2_warehouse_inventory_logs_meta_index');
        });
    }
};
