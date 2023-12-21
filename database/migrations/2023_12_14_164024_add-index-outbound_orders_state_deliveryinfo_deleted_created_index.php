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
            $table->index(['warehouse_id', 'state', 'delivery_info', 'deleted_at', 'created_at']);
            // 接下来这个索引在某些开发环境不存在
            $index = collect(
                DB::select(
                    "SELECT indexname FROM pg_indexes WHERE tablename = ? AND indexname = ?",
                    ['outbound_orders', 'outbound_orders_user_id_deleted_created_at_index']
                )
            )->first();
            // 本条索引只在生产环境上存在，为了避免删除报错，这里要判断是否存在，如果存在就删除
            if (!is_null($index)) {
                // 删除原本索引
                $table->dropIndex('outbound_orders_user_id_deleted_created_at_index');
            }
            // outbound_orders_warehouse_id_shipping_channel_key_deleted_at_cr
            $index = collect(
                DB::select(
                    "SELECT indexname FROM pg_indexes WHERE tablename = ? AND indexname = ?",
                    ['outbound_orders', 'outbound_orders_warehouse_id_shipping_channel_key_deleted_at_cr']
                )
            )->first();
            // 本条索引如果在回滚之后会产生， 如果本迁移文件运行多次，那么这条也要删除掉，正常迁移流程里面，这条索引是不存在的
            if (!is_null($index)) {
                // 删除原本索引
                $table->dropIndex('outbound_orders_warehouse_id_shipping_channel_key_deleted_at_cr');
            }
            // 重新创建索引
            $table->index(['warehouse_id', 'shipping_channel_key', 'deleted_at', 'created_at', 'user_id']);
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
            $table->dropIndex(['warehouse_id', 'state', 'delivery_info', 'deleted_at', 'created_at']);
            $table->dropIndex(['warehouse_id', 'shipping_channel_key', 'deleted_at', 'created_at', 'user_id']);
            $table->index(['warehouse_id', 'shipping_channel_key', 'deleted_at', 'created_at']);
        });
    }
};
