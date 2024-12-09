<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 去掉 表中的 data_type 字段
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouse_storages', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('warehouse_storage_box_commodities', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('warehouse_storage_boxes', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('inbound_order_box_items', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('warehouse_storage_histories', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('putaway_warehouse_storage_batches', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });

        Schema::table('putaway_warehouse_commodity_batches', function (Blueprint $table) {
            $table->dropColumn('data_type');
        });
    }

    public function down(): void
    {
        Schema::table('', function (Blueprint $table) {
            //
        });
    }
};
