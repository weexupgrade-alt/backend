<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddOutOfStockToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->timestamp('confirm_at')->nullable();
            $table->boolean('stock_sufficiency')->nullable()->default(null)->comment('true=有货；false=缺货；null=订单处于未确认\已结束\已删除等状态');
            $table->index('confirm_at');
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
            $table->dropIndex('confirm_at');
            $table->dropColumn('confirm_at');
            $table->dropColumn('stock_sufficiency');
        });
    }
}
