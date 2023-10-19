<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {

// warehouses_storages
//- storage_area + commodity_id + warehouse_id + container_id
//- container_id + storage_area
//- commodity_id + warehouse_id
//
//warehouses_storage_commodities
//- storage_area + commodity_id + warehouse_id + container_id
//- container_id + storage_area
//- commodity_id+ warehouse_id


//warehouse_commodities_transfer
//- warehouse_id
//- user_id
//- source_id + source
//- commodity_id + warehouse_id
//recommend_warehouses_storage
//- source_id  + source_type
//- commodity_id + warehouse_id
//- storage_area + commodity_id + warehouse_id + container_id
//- container_id + storage_area
//- user_id
//- warehouses_storages_id
//
//warehouses_commodities_areas
//- storage_area + commodity_id  + warehouse_id
//- commodity_id + warehouse_id
//
//warehouses_storage_commodities_backlogs
//- source_id + source
//- storage_area + commodity_id + warehosue_id + container_id + status
//- commodity_id + warehosue_id
//- batch_id
//- warehouses_storages_id
//
//warehouse_storage_tasks
//- commodity_id + warehosue_id + status
//- source_id  + source_type
//- user_id
//
//warehouse_storage_task_logs
//- task_id
//
//warehouse_entries_stocktake
//- status
//- source_id + source + status
//- user_id
//
//warehouse_entries_stocktake_item
//- stocktake_id
//- commodity_id + warehouse_id
//- warehouse_id
//- user_id
//
//warehouse_storage_transfer_logs
//- from_warehouses_storages_id
//- to_warehouses_storages_id
//- from_container_id + from_storage_area
//- to_container_id + from_storage_area
//- commodity_id + warehouse_id
//- batch_id
//- source_id + source
//
//order_items
//- lock_status
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id'], 'warehouses_storages_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->index(['container_id', 'storage_area'], 'warehouses_storages_container_id_storage_area_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouses_storages_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id'], 'warehouses_storage_commodities_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->index(['container_id', 'storage_area'], 'warehouses_storage_commodities_container_id_storage_area_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouses_storage_commodities_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouse_commodities_transfer', function (Blueprint $table) {
            $table->index(['warehouse_id'], 'warehouse_commodities_transfer_warehouse_id_index');
            $table->index(['user_id'], 'warehouse_commodities_transfer_user_id_index');
            $table->index(['source_id', 'source'], 'warehouse_commodities_transfer_source_id_source_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouse_commodities_transfer_commodity_id_warehouse_id_index');
        });
        Schema::table('recommend_warehouses_storage', function (Blueprint $table) {
            $table->index(['source_id', 'source_type'], 'recommend_warehouses_storage_source_id_source_type_index');
            $table->index(['commodity_id', 'warehouse_id'], 'recommend_warehouses_storage_commodity_id_warehouse_id_index');
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id'], 'recommend_warehouses_storage_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->index(['container_id', 'storage_area'], 'recommend_warehouses_storage_container_id_storage_area_index');
            $table->index(['user_id'], 'recommend_warehouses_storage_user_id_index');
            $table->index(['warehouses_storages_id'], 'recommend_warehouses_storage_warehouses_storages_id_index');
        });
        Schema::table('warehouses_commodities_areas', function (Blueprint $table) {
            $table->index(['storage_area', 'commodity_id', 'warehouse_id'], 'warehouses_commodities_areas_storage_area_commodity_id_warehouse_id_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouses_commodities_areas_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->index(['source_id', 'source'], 'warehouses_storage_commodities_backlogs_source_id_source_index');
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id', 'status'], 'warehouses_storage_commodities_backlogs_storage_area_commodity_id_warehouse_id_container_id_status_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouses_storage_commodities_backlogs_commodity_id_warehouse_id_index');
            $table->index(['batch_id'], 'warehouses_storage_commodities_backlogs_batch_id_index');
            $table->index(['warehouses_storages_id'], 'warehouses_storage_commodities_backlogs_warehouses_storages_id_index');
        });
        Schema::table('warehouse_storage_tasks', function (Blueprint $table) {
            $table->index(['commodity_id', 'warehouse_id', 'status'], 'warehouse_storage_tasks_commodity_id_warehouse_id_status_index');
            $table->index(['source_id', 'source_type'], 'warehouse_storage_tasks_source_id_source_type_index');
            $table->index(['user_id'], 'warehouse_storage_tasks_user_id_index');
        });
        Schema::table('warehouse_storage_task_logs', function (Blueprint $table) {
            $table->index(['task_id'], 'warehouse_storage_task_logs_task_id_index');
        });
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->index(['status'], 'warehouse_entries_stocktake_status_index');
            $table->index(['source_id', 'source', 'status'], 'warehouse_entries_stocktake_source_id_source_status_index');
            $table->index(['user_id'], 'warehouse_entries_stocktake_user_id_index');
        });
        Schema::table('warehouse_entries_stocktake_item', function (Blueprint $table) {
            $table->index(['stocktake_id'], 'warehouse_entries_stocktake_item_stocktake_id_index');
            $table->index(['commodity_id', 'warehouse_id'], 'warehouse_entries_stocktake_item_commodity_id_warehouse_id_index');
            $table->index(['warehouse_id'], 'warehouse_entries_stocktake_item_warehouse_id_index');
            $table->index(['user_id'], 'warehouse_entries_stocktake_item_user_id_index');
        });
        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->index(['from_warehouses_storages_id'], 'warehouse_storage_transfer_logs_from_warehouses_storages_id_index');
            $table->index(['to_warehouses_storages_id'], 'warehouse_storage_transfer_logs_to_warehouses_storages_id_index');
            $table->index(['from_container_id', 'from_storage_area'], 'warehouse_storage_transfer_logs_from_container_id_from_storage_area_index');
            $table->index(['to_container_id', 'from_storage_area'], 'warehouse_storage_transfer_logs_to_container_id_from_storage_area_index');
        });
    }

    public function down(): void
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->dropIndex('warehouses_storages_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->dropIndex('warehouses_storages_container_id_storage_area_index');
            $table->dropIndex('warehouses_storages_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropIndex('warehouses_storage_commodities_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->dropIndex('warehouses_storage_commodities_container_id_storage_area_index');
            $table->dropIndex('warehouses_storage_commodities_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouse_commodities_transfer', function (Blueprint $table) {
            $table->dropIndex('warehouse_commodities_transfer_warehouse_id_index');
            $table->dropIndex('warehouse_commodities_transfer_user_id_index');
            $table->dropIndex('warehouse_commodities_transfer_source_id_source_index');
            $table->dropIndex('warehouse_commodities_transfer_commodity_id_warehouse_id_index');
        });
        Schema::table('recommend_warehouses_storage', function (Blueprint $table) {
            $table->dropIndex('recommend_warehouses_storage_source_id_source_type_index');
            $table->dropIndex('recommend_warehouses_storage_commodity_id_warehouse_id_index');
            $table->dropIndex('recommend_warehouses_storage_storage_area_commodity_id_warehouse_id_container_id_index');
            $table->dropIndex('recommend_warehouses_storage_container_id_storage_area_index');
            $table->dropIndex('recommend_warehouses_storage_user_id_index');
            $table->dropIndex('recommend_warehouses_storage_warehouses_storages_id_index');
        });
        Schema::table('warehouses_commodities_areas', function (Blueprint $table) {
            $table->dropIndex('warehouses_commodities_areas_storage_area_commodity_id_warehouse_id_index');
            $table->dropIndex('warehouses_commodities_areas_commodity_id_warehouse_id_index');
        });
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->dropIndex('warehouses_storage_commodities_backlogs_source_id_source_index');
            $table->dropIndex('warehouses_storage_commodities_backlogs_storage_area_commodity_id_warehouse_id_container_id_status_index');
            $table->dropIndex('warehouses_storage_commodities_backlogs_commodity_id_warehouse_id_index');
            $table->dropIndex('warehouses_storage_commodities_backlogs_batch_id_index');
            $table->dropIndex('warehouses_storage_commodities_backlogs_warehouses_storages_id_index');
        });
        Schema::table('warehouse_storage_tasks', function (Blueprint $table) {
            $table->dropIndex('warehouse_storage_tasks_commodity_id_warehouse_id_status_index');
            $table->dropIndex('warehouse_storage_tasks_source_id_source_type_index');
            $table->dropIndex('warehouse_storage_tasks_user_id_index');
        });
        Schema::table('warehouse_storage_task_logs', function (Blueprint $table) {
            $table->dropIndex('warehouse_storage_task_logs_task_id_index');
        });
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->dropIndex('warehouse_entries_stocktake_status_index');
            $table->dropIndex('warehouse_entries_stocktake_source_id_source_status_index');
            $table->dropIndex('warehouse_entries_stocktake_user_id_index');
        });
        Schema::table('warehouse_entries_stocktake_item', function (Blueprint $table) {
            $table->dropIndex('warehouse_entries_stocktake_item_stocktake_id_index');
            $table->dropIndex('warehouse_entries_stocktake_item_commodity_id_warehouse_id_index');
            $table->dropIndex('warehouse_entries_stocktake_item_warehouse_id_index');
            $table->dropIndex('warehouse_entries_stocktake_item_user_id_index');
        });
        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->dropIndex('warehouse_storage_transfer_logs_from_warehouses_storages_id_index');
            $table->dropIndex('warehouse_storage_transfer_logs_to_warehouses_storages_id_index');
            $table->dropIndex('warehouse_storage_transfer_logs_from_container_id_from_storage_area_index');
            $table->dropIndex('warehouse_storage_transfer_logs_to_container_id_from_storage_area_index');
        });
    }
};
