<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->boolean('stock_sufficiency')->nullable()->default(null)->comment('true=有货；false=缺货；null=订单处于未确认\已结束\已删除等状态');
            $table->bigInteger('batch_id')->unsigned()->nullable()->default(null)->comment('批次ID');
            $table->timestamp('confirm_at')->nullable();
            $table->index('confirm_at');
        });
    }

    public function down()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('stock_sufficiency');
            $table->dropColumn('batch_id');
            $table->dropIndex('confirm_at');
            $table->dropColumn('confirm_at');
        });
    }
};
