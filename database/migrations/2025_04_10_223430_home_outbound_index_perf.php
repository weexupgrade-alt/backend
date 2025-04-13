<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class HomeOutboundIndexPerf extends Migration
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
            if ($this->hasIndex('outbound_orders', 'outbound_orders_user_id_deleted_created_at_index')) {
                $table->dropIndex('outbound_orders_user_id_deleted_created_at_index');
                $table->index(['user_id', 'state', 'warehouse_id', 'deleted_at', 'created_at'], 'outbound_orders_user_id_deleted_created_at_index');
            }
            if (!$this->hasIndex('outbound_orders', 'outbound_orders_user_id_created_id_index')) {
                $table->index(['user_id', 'warehouse_id', 'created_at', 'id'], 'outbound_orders_user_id_created_id_index');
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
            if ($this->hasIndex('outbound_orders', 'outbound_orders_user_id_deleted_created_at_index')) {
                $table->dropIndex('outbound_orders_user_id_deleted_created_at_index');
                $table->index(['user_id', 'warehouse_id', 'state', 'deleted_at', 'created_at'], 'outbound_orders_user_id_deleted_created_at_index');
            }
            if ($this->hasIndex('outbound_orders', 'outbound_orders_user_id_created_id_index')) {
                $table->dropIndex('outbound_orders_user_id_created_id_index');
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
