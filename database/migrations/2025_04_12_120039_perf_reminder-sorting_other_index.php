<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class PerfReminderSortingOtherIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            //CREATE INDEX outbound_orders_reminder_sorting_index ON outbound_orders (
            //        warehouse_id,
            //        stock_sufficiency,
            //        created_at,
            //        state,
            //        deleted_at
            //);
            if (!$this->hasIndex("outbound_orders", "outbound_orders_reminder_sorting_index")) {
                $table->index(['warehouse_id', 'stock_sufficiency', 'created_at', 'state', 'deleted_at'], 'outbound_orders_reminder_sorting_index');
            }
        });
        Schema::table('warehouse_storages', function (Blueprint $table) {
            //CREATE INDEX warehouse_storages_commodity_updated_is_transport_index  on warehouse_storages (
            //  commodity_id, updated_at, is_transport,deleted_at
            //);
            if (!$this->hasIndex("warehouse_storages", "warehouse_storages_commodity_updated_is_transport_index")) {
                $table->index(['commodity_id', 'updated_at', 'is_transport', 'deleted_at'], 'warehouse_storages_commodity_updated_is_transport_index');
            }
        });
        Schema::table('order_items', function (Blueprint $table) {
            //CREATE INDEX order_items_commodity_type_delete_index  on order_items (
            //commodity_id, orderable_type, deleted_at
            //) INCLUDE (count);
            if (!$this->hasIndex("order_items", "order_items_commodity_type_delete_index")) {
                DB::statement("CREATE INDEX order_items_commodity_type_delete_index on order_items (commodity_id, orderable_type, deleted_at) INCLUDE (count)");
            }
        });
        //CREATE INDEX inbound_order_box_items_commodity_box_index  on inbound_order_box_items (
        //commodity_id, deleted_at,box_id
        //) INCLUDE (count);
        Schema::table('inbound_order_box_items', function (Blueprint $table) {
            if (!$this->hasIndex("inbound_order_box_items", "inbound_order_box_items_commodity_box_index")) {
                DB::statement("CREATE INDEX inbound_order_box_items_commodity_box_index on inbound_order_box_items (commodity_id, deleted_at,box_id) INCLUDE (count)");
            }
        });
        //drop index unique_commodities_user_id_category_id_index;
        //create index commodities_user_id_category_state_deleted_index on commodities(
        //  user_id,category_id, state, deleted_at
        //)
        Schema::table('commodities', function (Blueprint $table) {
            if ($this->hasIndex("commodities", "unique_commodities_user_id_category_id_index")) {
                $table->dropIndex("unique_commodities_user_id_category_id_index");
                $table->index(['user_id', 'category_id', 'state', 'deleted_at'], 'commodities_user_id_category_state_deleted_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("set statement_timeout=0;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            if ($this->hasIndex("outbound_orders", "outbound_orders_reminder_sorting_index")) {
                $table->dropIndex("outbound_orders_reminder_sorting_index");
            }
        });
        Schema::table('warehouse_storages', function (Blueprint $table) {
            if ($this->hasIndex("warehouse_storages", "warehouse_storages_commodity_updated_is_transport_index")) {
                $table->dropIndex("warehouse_storages_commodity_updated_is_transport_index");
            }
        });
        Schema::table('order_items', function (Blueprint $table) {
            if ($this->hasIndex("order_items", "order_items_commodity_type_delete_index")) {
                $table->dropIndex("order_items_commodity_type_delete_index");
            }
        });
        Schema::table('inbound_order_box_items', function (Blueprint $table) {
            if ($this->hasIndex("inbound_order_box_items", "inbound_order_box_items_commodity_box_index")) {
                $table->dropIndex("inbound_order_box_items_commodity_box_index");
            }
        });
        Schema::table('commodities', function (Blueprint $table) {
            if ($this->hasIndex("commodities", "commodities_user_id_category_state_deleted_index")) {
                $table->dropIndex("commodities_user_id_category_state_deleted_index");
            }
            if (!$this->hasIndex("commodities", "unique_commodities_user_id_category_id_index")) {
                $table->index(['user_id', 'category_id'], 'unique_commodities_user_id_category_id_index');
            }
        });

    }

    /**
     * 检查对应名称的索引是否存在
     * @return bool
     */
    private function hasIndex($tableName, $indexName)
    {
        $sql = "SELECT indexname from pg_indexes where schemaname='public' and tablename='{$tableName}' and indexname='{$indexName}'";
        $check = DB::select($sql);
        return count($check) > 0;
    }
}
