<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class RemoveIdxOutboundOrdersOptimalIndex extends Migration
{
    /**
     * 删除outbound_orders表上的idx_outbound_orders_optimal索引
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex('idx_outbound_orders_optimal');
        });
    }

    /**
     * 恢复outbound_orders表上的idx_outbound_orders_optimal索引
     * 包含字段：warehouse_id, state, order_type, deleted_at, stock_sufficiency DESC, id DESC
     *
     * @return void
     */
    public function down()
    {
        DB::select("SET statement_timeout = 0");
        DB::statement('CREATE INDEX idx_outbound_orders_optimal ON outbound_orders (warehouse_id, state, order_type, deleted_at, stock_sufficiency DESC, id DESC)');
    }
}
