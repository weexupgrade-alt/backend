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
        Schema::table('admin_role_permissions', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('admin_roles', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('admin_user_permissions', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('commodity_discard_records', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('manifests', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('packing_materials', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_stocktake_recommend_storage_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
//        Schema::table('rules', function (Blueprint $table) {
//            $table->softDeletes();
//        });
        Schema::table('settings', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('state_machine_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('user_arrearage_notices', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('user_employee_roles', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('user_employees', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouses', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storage_task_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storage_tasks', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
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
        Schema::table('admin_role_permissions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('admin_roles', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('admin_user_permissions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('commodity_discard_records', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('manifests', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('packing_materials', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_stocktake_recommend_storage_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
//        Schema::table('rules', function (Blueprint $table) {
//            $table->dropSoftDeletes();
//        });
        Schema::table('settings', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('state_machine_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('user_arrearage_notices', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('user_employee_roles', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('user_employees', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_shipping_channels', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storage_task_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storage_tasks', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
