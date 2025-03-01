<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OptimizationDbIndexProblem extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        //删除outbound_orders表的从未使用索引
        Schema::table('outbound_orders', function (Blueprint $table) {
            //outbound_orders_confirm_at_index索引
            if ($this->hasIndex('outbound_orders', 'outbound_orders_confirm_at_index')) {
                $table->dropIndex('outbound_orders_confirm_at_index');
            }
            //outbound_orders_osm_packing_is_closeout_index索引
            if ($this->hasIndex('outbound_orders', 'outbound_orders_osm_packing_is_closeout_index')) {
                $table->dropIndex('outbound_orders_osm_packing_is_closeout_index');
            }
            //outbound_orders_dhl_packing_is_closeout_index索引
            if ($this->hasIndex('outbound_orders', 'outbound_orders_dhl_packing_is_closeout_index')) {
                $table->dropIndex('outbound_orders_dhl_packing_is_closeout_index');
            }
            //outbound_orders_shop_name_index索引
            if ($this->hasIndex('outbound_orders', 'outbound_orders_shop_name_index')) {
                $table->dropIndex('outbound_orders_shop_name_index');
            }
            //outbound_orders_sales_order_id_index索引
            if ($this->hasIndex('outbound_orders', 'outbound_orders_sales_order_id_index')) {
                $table->dropIndex('outbound_orders_sales_order_id_index');
            }
            //deleted_at_created_at_index索引
            if ($this->hasIndex('outbound_orders', 'deleted_at_created_at_index')) {
                $table->dropIndex('deleted_at_created_at_index');
            }
        });
        //删除rules表索引
        Schema::table('rules', function (Blueprint $table) {
            //rules_v0_index索引和rules_v0_v1_v2_index重合
            if ($this->hasIndex('rules', 'rules_v0_index')) {
                $table->dropIndex('rules_v0_index');
            }
        });
        //删除return_orders表未使用的索引return_orders_dhl_packing_is_closeout_index索引
        Schema::table('return_orders', function (Blueprint $table) {
            if ($this->hasIndex('return_orders', 'return_orders_dhl_packing_is_closeout_index')) {
                $table->dropIndex('return_orders_dhl_packing_is_closeout_index');
            }
        });
        //删除return_plan_entries表的未使用的索引return_plan_entries_state_index和return_plan_entries_is_truck_index索引
        Schema::table('return_plan_entries', function (Blueprint $table) {
            if ($this->hasIndex('return_plan_entries', 'return_plan_entries_is_truck_index')) {
                $table->dropIndex('return_plan_entries_is_truck_index');
            }
            if ($this->hasIndex('return_plan_entries', 'return_plan_entries_state_index')) {
                $table->dropIndex('return_plan_entries_state_index');
            }
        });
        //删除return_plan_entry_boxes表的未使用的索引return_plan_entry_boxes_container_id_index索引
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            if ($this->hasIndex('return_plan_entry_boxes', 'return_plan_entry_boxes_container_id_index')) {
                $table->dropIndex('return_plan_entry_boxes_container_id_index');
            }
        });
        //新增charge_schedules表联合索引schedule_symbol，type，type_id
        //时间太长，先注释掉等下批来分开执行
        /*Schema::table('charge_schedules', function (Blueprint $table) {
            if (!$this->hasIndex('charge_schedules', 'charge_schedules_schedule_symbol_type_type_id_index')) {
                $table->index(['schedule_symbol', 'type', 'type_id'], 'charge_schedules_schedule_symbol_type_type_id_index');
            }
        });*/
        //删除commodity_warehouses表的v2_commodity_warehouses_warehouse_id_index索引
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            if ($this->hasIndex('commodity_warehouses', 'v2_commodity_warehouses_warehouse_id_index')) {
                $table->dropIndex('v2_commodity_warehouses_warehouse_id_index');
            }
        });
        //删除warehouse_storage_putaway_hold_logs表的索引
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            if ($this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_storage_area_index')) {
                $table->dropIndex('warehouse_storage_putaway_hold_logs_storage_area_index');
            }
            if ($this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_warehouse_id_index')) {
                $table->dropIndex('warehouse_storage_putaway_hold_logs_warehouse_id_index');
            }
            //新增warehouse_storage_putaway_hold_logs表联合索引warehouse_id，storage_area，container_id
            if (!$this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_area_container_id_index')) {
                $table->index(['warehouse_id', 'storage_area', 'container_id'], 'warehouse_storage_putaway_hold_logs_area_container_id_index');
            }
        });
        //删除order_items表的order_items_orderable_id_index索引
        Schema::table('order_items', function (Blueprint $table) {
            if ($this->hasIndex('order_items', 'order_items_orderable_id_index')) {
                $table->dropIndex('order_items_orderable_id_index');
            }
            //新增order_items表联合索引orderable_id，orderable_type
            if (!$this->hasIndex('order_items', 'order_items_orderable_id_orderable_type_index')) {
                $table->index(['orderable_id', 'orderable_type'], 'order_items_orderable_id_orderable_type_index');
            }
        });
        //删除robot_order_job_pickings表的robot_order_job_picks_label_sn_index索引
        Schema::table('robot_order_job_pickings', function (Blueprint $table) {
            if ($this->hasIndex('robot_order_job_pickings', 'robot_order_job_picks_label_sn_index')) {
                $table->dropIndex('robot_order_job_picks_label_sn_index');
            }
        });
        //新增temu_query_push_success_logs表的USING btree ((append->>'temu_query_order_lists_id'))索引
        if (!$this->hasIndex('temu_query_push_success_logs', 'temu_query_push_success_logs_order_lists_id_index')) {
            DB::statement("CREATE INDEX temu_query_push_success_logs_order_lists_id_index ON temu_query_push_success_logs USING btree((append->>'temu_query_order_lists_id'))");
        }
        //新增temu_query_push_success_logs表的USING btree ((append->>'temu_query_bulk_order_lists_id'))索引
        if (!$this->hasIndex('temu_query_push_success_logs', 'temu_query_push_success_bulk_order_lists_id_index')) {
            DB::statement("CREATE INDEX temu_query_push_success_bulk_order_lists_id_index ON temu_query_push_success_logs USING btree((append->>'temu_query_bulk_order_lists_id'))");
        }
        //新增backend_task表的gin (params)索引
        if (!$this->hasIndex('backend_task', 'backend_task_params_gin_index')) {
            DB::statement('CREATE INDEX backend_task_params_gin_index ON backend_task USING gin("params")');
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("set statement_timeout=0;");
        //新增outbound_orders表的索引
        Schema::table('outbound_orders', function (Blueprint $table) {
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_confirm_at_index')) {
                $table->index('confirm_at', 'outbound_orders_confirm_at_index');
            }
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_osm_packing_is_closeout_index')) {
                $table->index('osm_packing_is_closeout', 'outbound_orders_osm_packing_is_closeout_index');
            }
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_dhl_packing_is_closeout_index')) {
                $table->index('dhl_packing_is_closeout', 'outbound_orders_dhl_packing_is_closeout_index');
            }
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_shop_name_index')) {
                $table->index('shop_name', 'outbound_orders_shop_name_index');
            }
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_sales_order_id_index')) {
                $table->index('sales_order_id', 'outbound_orders_sales_order_id_index');
            }
            if (!$this->hasIndex('outbound_orders', 'deleted_at_created_at_index')) {
                $table->index(['deleted_at', 'created_at'], 'deleted_at_created_at_index');
            }
        });
        //新增rules表rules_ptype_index和rules_v0_index和rules_v2_index索引
        Schema::table('rules', function (Blueprint $table) {
            if (!$this->hasIndex('rules', 'rules_v0_index')) {
                $table->index('v0', 'rules_v0_index');
            }
        });
        //新增return_orders表return_orders_dhl_packing_is_closeout_index索引
        Schema::table('return_orders', function (Blueprint $table) {
            if (!$this->hasIndex('return_orders', 'return_orders_dhl_packing_is_closeout_index')) {
                $table->index('dhl_packing_is_closeout', 'return_orders_dhl_packing_is_closeout_index');
            }
        });
        //新增return_plan_entries表的return_plan_entries_state_index和return_plan_entries_is_truck_index索引
        Schema::table('return_plan_entries', function (Blueprint $table) {
            if (!$this->hasIndex('return_plan_entries', 'return_plan_entries_is_truck_index')) {
                $table->index('is_truck', 'return_plan_entries_is_truck_index');
            }
            if (!$this->hasIndex('return_plan_entries', 'return_plan_entries_state_index')) {
                $table->index('state', 'return_plan_entries_state_index');
            }
        });
        //新增return_plan_entry_boxes表的和return_plan_entry_boxes_container_id_index索引
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            if (!$this->hasIndex('return_plan_entry_boxes', 'return_plan_entry_boxes_container_id_index')) {
                $table->index('container_id', 'return_plan_entry_boxes_container_id_index');
            }
        });

        //删除charge_schedules表的charge_schedules_schedule_symbol_type_type_id_index索引
        //时间太长，先注释掉等下批来分开执行
        /*Schema::table('charge_schedules', function (Blueprint $table) {
            if ($this->hasIndex('charge_schedules', 'charge_schedules_schedule_symbol_type_type_id_index')) {
                $table->dropIndex('charge_schedules_schedule_symbol_type_type_id_index');
            }
        });*/

        //新增warehouse_storage_putaway_hold_logs表的索引
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            if (!$this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_storage_area_index')) {
                $table->index('storage_area', 'warehouse_storage_putaway_hold_logs_storage_area_index');
            }
            if (!$this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_warehouse_id_index')) {
                $table->index('warehouse_id', 'warehouse_storage_putaway_hold_logs_warehouse_id_index');
            }
            //删除warehouse_storage_putaway_hold_logs表索引warehouse_id，storage_area，container_id
            if ($this->hasIndex('warehouse_storage_putaway_hold_logs', 'warehouse_storage_putaway_hold_logs_area_container_id_index')) {
                $table->dropIndex('warehouse_storage_putaway_hold_logs_area_container_id_index');
            }
        });
        //新增order_items表的order_items_orderable_id_index索引
        Schema::table('order_items', function (Blueprint $table) {
            if (!$this->hasIndex('order_items', 'order_items_orderable_id_index')) {
                $table->index('orderable_id', 'order_items_orderable_id_index');
            }
            //删除order_items表联合索引orderable_id，orderable_type
            if ($this->hasIndex('order_items', 'order_items_orderable_id_orderable_type_index')) {
                $table->dropIndex('order_items_orderable_id_orderable_type_index');
            }
        });
        //新增robot_order_job_pickings表的robot_order_job_picks_label_sn_index索引
        Schema::table('robot_order_job_pickings', function (Blueprint $table) {
            if (!$this->hasIndex('robot_order_job_pickings', 'robot_order_job_picks_label_sn_index')) {
                $table->index('label_sn', 'robot_order_job_picks_label_sn_index');
            }
        });
        //删除temu_query_push_success_logs表的temu_query_push_success_logs_append_list_id_index索引
        if ($this->hasIndex('temu_query_push_success_logs', 'temu_query_push_success_logs_order_lists_id_index')) {
            DB::statement('DROP INDEX IF EXISTS temu_query_push_success_logs_order_lists_id_index');
        }
        //删除temu_query_push_success_logs表的temu_query_push_success_bulk_order_lists_id_index索引
        if (!$this->hasIndex('temu_query_push_success_logs', 'temu_query_push_success_bulk_order_lists_id_index')) {
            DB::statement('DROP INDEX IF EXISTS temu_query_push_success_bulk_order_lists_id_index');
        }
        //删除backend_task表的backend_task_params_gin_index索引
        if ($this->hasIndex('backend_task', 'backend_task_params_gin_index')) {
            DB::statement('DROP INDEX IF EXISTS backend_task_params_gin_index');
        }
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
