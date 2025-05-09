<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OptimizationDbIndex0305Problem extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");

        //create index messages_recipient_id_status_delete_idx on messages(recipient_id,status,deleted_at)
        Schema::table('messages', function (Blueprint $table) {
            if (!$this->hasIndex('messages', 'messages_recipient_id_status_delete_idx')) {
                $table->index(['recipient_id', 'status', 'deleted_at'], 'messages_recipient_id_status_delete_idx');
            }
            //drop index messages_recipient_id_status_index
            if ($this->hasIndex('messages', 'messages_recipient_id_status_index')) {
                $table->dropIndex('messages_recipient_id_status_index');
            }
        });
        //create index backlogs_storage_warehouse_status_id_idx on warehouse_storage_commodity_backlogs(warehouses_storages_id,warehouse_id,status);
        Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
            if (!$this->hasIndex('warehouse_storage_commodity_backlogs', 'backlogs_storage_warehouse_status_id_idx')) {
                $table->index(['warehouses_storages_id', 'warehouse_id', 'status'], 'backlogs_storage_warehouse_status_id_idx');
            }
            //drop index warehouses_storage_commodities_backlogs_warehouses_storages_id_;
            if ($this->hasIndex('warehouse_storage_commodity_backlogs', 'warehouses_storage_commodities_backlogs_warehouses_storages_id_')) {
                $table->dropIndex('warehouses_storage_commodities_backlogs_warehouses_storages_id_');
            }
        });
        //create index outbound_orders_stock_sufficiency_transport_state_idx on outbound_orders(user_id,stock_sufficiency,is_transport,state);
        Schema::table('outbound_orders', function (Blueprint $table) {
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_stock_sufficiency_transport_state_idx')) {
                $table->index(['user_id', 'stock_sufficiency', 'is_transport', 'state'], 'outbound_orders_stock_sufficiency_transport_state_idx');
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
        Schema::table('messages', function (Blueprint $table) {
            //drop index messages_recipient_id_status_index
            if ($this->hasIndex('messages', 'messages_recipient_id_status_delete_idx')) {
                $table->dropIndex('messages_recipient_id_status_delete_idx');
            }
            if (!$this->hasIndex('messages', 'messages_recipient_id_status_index')) {
                $table->index(['recipient_id', 'status'], 'messages_recipient_id_status_index');
            }
        });
        Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
            if ($this->hasIndex('warehouse_storage_commodity_backlogs', 'backlogs_storage_warehouse_status_id_idx')) {
                $table->dropIndex('backlogs_storage_warehouse_status_id_idx');
            }
            if (!$this->hasIndex('warehouse_storage_commodity_backlogs', 'warehouses_storage_commodities_backlogs_warehouses_storages_id_')) {
                $table->index('warehouses_storages_id','warehouses_storage_commodities_backlogs_warehouses_storages_id_');
            }
        });
        //drop index outbound_orders_stock_sufficiency_transport_state_idx
        Schema::table('outbound_orders', function (Blueprint $table) {
            if ($this->hasIndex('outbound_orders', 'outbound_orders_stock_sufficiency_transport_state_idx')) {
                $table->dropIndex('outbound_orders_stock_sufficiency_transport_state_idx');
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
