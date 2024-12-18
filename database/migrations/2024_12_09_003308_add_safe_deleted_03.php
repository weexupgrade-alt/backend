<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_deliveries', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_temp_boxes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('return_plan_entry_box_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('robot_event_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('robot_tote_bins', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('robot_tote_types', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('robot_totes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('robots', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storage_histories', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('inbound_order_box_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storages', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('inbound_order_stocktake_items', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('data_scope_permissions', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_deliveries', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_temp_boxes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('return_plan_entry_box_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('robot_event_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('robot_tote_bins', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('robot_tote_types', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('robot_totes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('robots', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storage_histories', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('inbound_order_box_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storages', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('inbound_order_stocktake_items', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('data_scope_permissions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
