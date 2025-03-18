<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class BackLogNewStatusIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        //create index backlogs_commodity_warehouse_id_status_index on warehouse_storage_commodity_backlogs (commodity_id,warehouse_id,status)
        if (!$this->hasIndex('warehouse_storage_commodity_backlogs', 'backlogs_commodity_warehouse_id_status_index')) {
            Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
                $table->index(['commodity_id', 'warehouse_id', 'status'], 'backlogs_commodity_warehouse_id_status_index');
            });
        }
        //删除warehouse_storage_commodity_backlogs表的warehouses_storage_commodities_backlogs_commodity_id_warehouse_index索引(重复索引)
        if ($this->hasIndex('warehouse_storage_commodity_backlogs', 'warehouses_storage_commodities_backlogs_commodity_id_warehouse_')) {
            Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
                $table->dropIndex('warehouses_storage_commodities_backlogs_commodity_id_warehouse_');
            });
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
        if ($this->hasIndex('warehouse_storage_commodity_backlogs', 'backlogs_commodity_warehouse_id_status_index')) {
            Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
                $table->dropIndex('backlogs_commodity_warehouse_id_status_index');
            });
        }
        if (!$this->hasIndex('warehouse_storage_commodity_backlogs', 'warehouses_storage_commodities_backlogs_commodity_id_warehouse_')) {
            Schema::table('warehouse_storage_commodity_backlogs', function (Blueprint $table) {
                $table->index(['commodity_id', 'warehouse_id'], 'warehouses_storage_commodities_backlogs_commodity_id_warehouse_');
            });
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
