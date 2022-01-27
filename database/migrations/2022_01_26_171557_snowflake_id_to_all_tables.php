<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class SnowflakeIdToAllTables
 * 给所有表自增id 改为 雪花id
 * 以下表未改为 snowid：
 * failed_jobs - 框架自带
 * log_request_month_xxx - 没必要
 * migrations - 框架自带
 * password_resets -- 框架自带、没有id
 * telescope_* 测试环境调试用，没必要
 * users 业务上不能改为雪花id
 * data_caches -- 待确认
 * import_tasks - uuid
 * warehouse_storage_rakes -- 需要迁移数据进新表的
 * warehouse_storage_stacks -- 需要迁移数据进新表的
 * commodity_categories -- 没有用到这个表
 */

class SnowflakeIdToAllTables extends Migration
{
    public function up()
    {
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('addresses', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('admin_roles', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('admin_users', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('audits', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_commodity_discard_records', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_temp_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_order_delivery_temp_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_packing_materials', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_storage_box_maps', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_storage_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('bulk_warehouse_storages', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('charge_details', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('commodities', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('commodity_categories', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('event_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('import_tasks', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('inventory_checks', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('manifests', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('model_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('mws_accounts', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });

        Schema::table('order_addresses', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('packing_materials', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('profit_records', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('reconcile_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('return_orders', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('return_plan_entry_errors', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('shopify_tokens', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('state_machine_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('statistical_data', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('timing_tasks', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('user_arrearage_notices', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('user_bills', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('user_employee_roles', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('user_employees', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('user_statements', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
        Schema::table('warehouse_handle_items', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('warehouse_storage_rakes', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
//        Schema::table('warehouse_storage_stacks', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('warehouses', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
//        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
//        Schema::table('warehouses_storages', function (Blueprint $table) {
//            $table->bigInteger('id')->unsigned()->change();
//        });
        Schema::table('wx_users', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->change();
        });
    }

    public function down()
    {
        //note: 这里严格来说是不可回滚的，如果表里已经有写入64为的雪花id,那么回滚为自增是会溢出报错的，
        //如果要回滚的话，需要先手动处理好id，确保回滚不会溢出
//        Schema::table('account_charge_orders', function (Blueprint $table) {
//            $table->integer('id')->change();
//        });
    }
}
