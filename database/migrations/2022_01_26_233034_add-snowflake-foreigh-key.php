<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 给外键引用也改为雪花算法
 */
class AddSnowflakeForeighKey extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->bigInteger('outbound_order_id')->unsigned()->change();
        });
        Schema::table('admin_users', function (Blueprint $table) {
            $table->bigInteger('role_id')->unsigned()->change();
            $table->bigInteger('parent_admin_id')->unsigned()->change();
            $table->bigInteger('default_warehouse')->unsigned()->change();
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('bulk_commodity_discard_records', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->bigInteger('order_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('box_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->bigInteger('delivery_id')->unsigned()->change();
            $table->bigInteger('packing_material_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_items', function (Blueprint $table) {
            $table->bigInteger('delivery_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_temp_boxes', function (Blueprint $table) {
            $table->bigInteger('delivery_id')->unsigned()->change();
            $table->bigInteger('packing_material_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->bigInteger('delivery_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
//            $table->bigInteger('orderId')->unsigned()->change(); //当前为 varchar 255 ，暂时不用改
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });

        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->bigInteger('box_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('bulk_storage_box_maps', function (Blueprint $table) {
            $table->bigInteger('bulk_storage_box_id')->unsigned()->change();
            $table->bigInteger('bulk_warehouse_entry_box_id')->unsigned()->change();
        });

        Schema::table('bulk_storage_boxes', function (Blueprint $table) {
            $table->bigInteger('container_id')->unsigned()->change();
        });

        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->bigInteger('container_id')->unsigned()->change();
        });

        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('box_id')->unsigned()->change();
        });

        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('entry_id')->unsigned()->change();
            $table->bigInteger('order_id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_storages', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('numeric_container_id')->unsigned()->change();
        });
        Schema::table('charge_details', function (Blueprint $table) {
            $table->bigInteger('chargeable_id')->unsigned()->change();
        });
        Schema::table('commodities', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });
        Schema::table('event_logs', function (Blueprint $table) {
            $table->bigInteger('actorable_id')->unsigned()->change();
            $table->bigInteger('targetable_id')->unsigned()->change();
        });
        Schema::table('inventory_checks', function (Blueprint $table) {
            $table->bigInteger('admin_user_id')->unsigned()->change();
        });

        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->bigInteger('commodityId')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('model_logs', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('order_id')->unsigned()->change();
            $table->bigInteger('entry_id')->unsigned()->change();
        });
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->bigInteger('orderable_id')->unsigned()->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->bigInteger('orderable_id')->unsigned()->change();
            $table->bigInteger('commodity_id')->unsigned()->change();
        });

        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->bigInteger('batch_id')->unsigned()->change();
            $table->bigInteger('entry_id')->unsigned()->change();
            $table->bigInteger('package_id')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('reconcile_logs', function (Blueprint $table) {
            $table->bigInteger('logable_id')->unsigned()->change();
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('reservable_id')->unsigned()->change();
        });
        Schema::table('return_orders', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('box_id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('entry_id')->unsigned()->change();
            $table->bigInteger('container_id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_errors', function (Blueprint $table) {
            $table->bigInteger('entry_id')->unsigned()->change();
        });
        Schema::table('state_machine_logs', function (Blueprint $table) {
            $table->bigInteger('logable_id')->unsigned()->change();
        });
//        Schema::table('support_tickets', function (Blueprint $table) {
//            $table->bigInteger('ticket_id')->unsigned()->change();
//        });
        Schema::table('user_bills', function (Blueprint $table) {
            $table->bigInteger('order_id')->unsigned()->change();
        });
        Schema::table('user_employees', function (Blueprint $table) {
            $table->bigInteger('role_id')->unsigned()->change();
        });
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->bigInteger('orderable_id')->unsigned()->change();
            $table->bigInteger('admin_user_id')->unsigned()->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->bigInteger('discounts_submitter_id')->unsigned()->change();
            $table->bigInteger('discounts_reviewer_id')->unsigned()->change();
            $table->bigInteger('admin_user_id')->unsigned()->change();
            $table->bigInteger('second_level_admin_id')->unsigned()->change();
            $table->bigInteger('default_warehouse')->unsigned()->change();
        });
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('box_id')->unsigned()->change();
        });
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('entry_id')->unsigned()->change();
        });
        Schema::table('warehouse_handle_items', function (Blueprint $table) {
            $table->bigInteger('warehouse_id')->unsigned()->change();
            $table->bigInteger('handleable_id')->unsigned()->change();
        });
        Schema::table('warehouse_storage_rakes', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('container_id')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('warehouse_storage_stacks', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('container_id')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });

//        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
//            $table->bigInteger('container_id')->unsigned()->change();
//        });
//        Schema::table('warehouses_storages', function (Blueprint $table) {
//            $table->bigInteger('commodity_id')->unsigned()->change();
//            $table->bigInteger('warehouse_id')->unsigned()->change();
//        });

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
