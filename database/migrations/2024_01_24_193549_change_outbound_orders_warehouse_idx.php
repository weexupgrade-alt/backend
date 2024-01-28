<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            if ($this->checkExistIndex()) {
                $table->dropIndex('outbound_orders_warehouse_id_deleted_created_at_index');
            }
            $table->index(['warehouse_id', 'user_id', 'deleted_at', 'created_at', 'shipping_channel_key'], 'outbound_orders_warehouse_id_deleted_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            if ($this->checkExistIndex()) {
                $table->dropIndex('outbound_orders_warehouse_id_deleted_created_at_index');
            }
            $table->index(['warehouse_id', 'deleted_at', 'created_at', 'shipping_channel_key'], 'outbound_orders_warehouse_id_deleted_created_at_index');
        });
    }

    /**
     * 检查对应名称的索引是否存在
     * @return bool
     */
    private function checkExistIndex()
    {
        $sql = "SELECT indexname from pg_indexes where schemaname='public' and tablename='outbound_orders' and indexname='outbound_orders_warehouse_id_deleted_created_at_index'";
        $check = DB::select($sql);
        return count($check) > 0;
    }
};
