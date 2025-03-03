<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OptimizationDbIndex0225Problem extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        //create index commodity_warehouses_warehouse_id_sorting_count_index on commodity_warehouses (warehouse_id,sorting_count);
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            if (!$this->hasIndex('commodity_warehouses', 'commodity_warehouses_warehouse_id_sorting_count_index')) {
                $table->index(['warehouse_id', 'sorting_count'], 'commodity_warehouses_warehouse_id_sorting_count_index');
            }
        });
        //create index inbound_order_boxes_order_id_index on inbound_order_boxes (order_id)
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            if (!$this->hasIndex('inbound_order_boxes', 'inbound_order_boxes_order_id_index')) {
                $table->index('order_id', 'inbound_order_boxes_order_id_index');
            }
        });
        // create index inbound_orders_user_warehouse_id_state_index on inbound_orders (user_id,warehouse_id,state);
        // create index inbound_orders_warehouse_state_user_id_index on inbound_orders (warehouse_id,user_id,state)
        Schema::table('inbound_orders', function (Blueprint $table) {
            if (!$this->hasIndex('inbound_orders', 'inbound_orders_user_warehouse_id_state_index')) {
                $table->index(['user_id', 'warehouse_id', 'state'], 'inbound_orders_user_warehouse_id_state_index');
            }
            if (!$this->hasIndex('inbound_orders', 'inbound_orders_warehouse_state_user_id_index')) {
                $table->index(['warehouse_id', 'state', 'user_id'], 'inbound_orders_warehouse_state_user_id_index');
            }
        });
        //create index return_orders_user_id_warehouse_id_state_index on return_orders (user_id,warehouse_id,state);
        //create index return_orders_warehouse_user_id_state_index on return_orders (warehouse_id,state,user_id);
        //create index return_orders_warehouse_tracking_no_index on return_orders (warehouse_id,tracking_no);
        Schema::table('return_orders', function (Blueprint $table) {
            if (!$this->hasIndex('return_orders', 'return_orders_user_id_warehouse_id_state_index')) {
                $table->index(['user_id', 'warehouse_id', 'state'], 'return_orders_user_id_warehouse_id_state_index');
            }
            if (!$this->hasIndex('return_orders', 'return_orders_warehouse_user_id_state_index')) {
                $table->index(['warehouse_id','state','user_id'], 'return_orders_warehouse_user_id_state_index');
            }
            if (!$this->hasIndex('return_orders', 'return_orders_warehouse_tracking_no_index')) {
                $table->index(['warehouse_id','tracking_no'], 'return_orders_warehouse_tracking_no_index');
            }
        });
        //create index users_api_token_index on users (api_token)
        Schema::table('users', function (Blueprint $table) {
            if (!$this->hasIndex('users', 'users_api_token_index')) {
                $table->index('api_token', 'users_api_token_index');
            }
        });
        //create index robot_order_job_order_completed_state_index on robot_order_job_tasks (order_completed,state)
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            if (!$this->hasIndex('robot_order_job_tasks', 'robot_order_job_order_completed_state_index')) {
                $table->index(['order_completed', 'state'], 'robot_order_job_order_completed_state_index');
            }
        });
        //create index warehouse_inventory_logs_user_id_event_change_index on warehouse_inventory_logs (user_id,event,warehouse_id,change_method)
        //create index warehouse_inventory_logs_add_quantity_index on warehouse_inventory_logs (add_quantity);
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            if (!$this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_user_id_event_change_index')) {
                $table->index(['user_id', 'event', 'warehouse_id', 'change_method'], 'warehouse_inventory_logs_user_id_event_change_index');
            }
            if (!$this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_add_quantity_index')) {
                $table->index('add_quantity', 'warehouse_inventory_logs_add_quantity_index');
            }
        });

        //create index warehouse_storage_box_commodities_mounted_count_index on warehouse_storage_box_commodities (mounted_count);
        Schema::table('warehouse_storage_box_commodities', function (Blueprint $table) {
            if (!$this->hasIndex('warehouse_storage_box_commodities', 'warehouse_storage_box_commodities_mounted_count_index')) {
                $table->index('mounted_count', 'warehouse_storage_box_commodities_mounted_count_index');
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
        //删除commodity_warehouses_warehouse_id_sorting_count_index索引
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            if ($this->hasIndex('commodity_warehouses', 'commodity_warehouses_warehouse_id_sorting_count_index')) {
                $table->dropIndex('commodity_warehouses_warehouse_id_sorting_count_index');
            }
        });
        //删除inbound_order_boxes_order_id_index索引
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            if ($this->hasIndex('inbound_order_boxes', 'inbound_order_boxes_order_id_index')) {
                $table->dropIndex('inbound_order_boxes_order_id_index');
            }
        });
        //回滚inbound_orders_user_warehouse_id_state_index索引
        Schema::table('inbound_orders', function (Blueprint $table) {
            if ($this->hasIndex('inbound_orders', 'inbound_orders_user_warehouse_id_state_index')) {
                $table->dropIndex('inbound_orders_user_warehouse_id_state_index');
            }
            if ($this->hasIndex('inbound_orders', 'inbound_orders_warehouse_state_user_id_index')) {
                $table->dropIndex('inbound_orders_warehouse_state_user_id_index');
            }
        });
        //回滚return_orders_user_id_warehouse_id_state_index索引
        Schema::table('return_orders', function (Blueprint $table) {
            if ($this->hasIndex('return_orders', 'return_orders_user_id_warehouse_id_state_index')) {
                $table->dropIndex('return_orders_user_id_warehouse_id_state_index');
            }
            if ($this->hasIndex('return_orders', 'return_orders_warehouse_user_id_state_index')) {
                $table->dropIndex('return_orders_warehouse_user_id_state_index');
            }
            if ($this->hasIndex('return_orders', 'return_orders_warehouse_tracking_no_index')) {
                $table->dropIndex('return_orders_warehouse_tracking_no_index');
            }
        });
        //回滚users_api_token_index索引
        Schema::table('users', function (Blueprint $table) {
            if ($this->hasIndex('users', 'users_api_token_index')) {
                $table->dropIndex('users_api_token_index');
            }
        });
        //回滚robot_order_job_order_completed_state_index索引
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            if ($this->hasIndex('robot_order_job_tasks', 'robot_order_job_order_completed_state_index')) {
                $table->dropIndex('robot_order_job_order_completed_state_index');
            }
        });
        //回滚warehouse_inventory_logs_user_id_event_change_index索引
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            if ($this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_user_id_event_change_index')) {
                $table->dropIndex('warehouse_inventory_logs_user_id_event_change_index');
            }
            if ($this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_add_quantity_index')) {
                $table->dropIndex('warehouse_inventory_logs_add_quantity_index');
            }
        });
        //回滚robot_order_job_order_completed_state_index索引
        Schema::table('warehouse_storage_box_commodities', function (Blueprint $table) {
            if ($this->hasIndex('warehouse_storage_box_commodities', 'warehouse_storage_box_commodities_mounted_count_index')) {
                $table->dropIndex('warehouse_storage_box_commodities_mounted_count_index');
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
