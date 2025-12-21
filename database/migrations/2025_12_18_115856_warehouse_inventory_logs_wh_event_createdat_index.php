<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WarehouseInventoryLogsWhEventCreatedatIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        //CREATE INDEX warehouse_inventory_logs_wh_event_createdat_index
        //ON warehouse_inventory_logs (warehouse_id, event, created_at,change_method)
        //WHERE deleted_at IS NULL;
        if (!$this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_wh_event_createdat_index')) {
            DB::statement("CREATE INDEX warehouse_inventory_logs_wh_event_createdat_index 
                                    ON warehouse_inventory_logs (warehouse_id, event, created_at,change_method) 
                                WHERE deleted_at IS NULL");
        }

        //CREATE INDEX warehouse_inventory_logs_userid_wh_event_createdat_index
        //ON warehouse_inventory_logs (user_id,warehouse_id, event, created_at,change_method)
        //WHERE deleted_at IS NULL;
        if (!$this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_userid_wh_event_createdat_index')) {
            DB::statement("CREATE INDEX warehouse_inventory_logs_userid_wh_event_createdat_index 
                                    ON warehouse_inventory_logs (user_id,warehouse_id, event, created_at,change_method) 
                                WHERE deleted_at IS NULL");
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if ($this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_wh_event_createdat_index')) {
            DB::statement("DROP INDEX warehouse_inventory_logs_wh_event_createdat_index");
        }
        if ($this->hasIndex('warehouse_inventory_logs', 'warehouse_inventory_logs_userid_wh_event_createdat_index')) {
            DB::statement("DROP INDEX warehouse_inventory_logs_userid_wh_event_createdat_index");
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
