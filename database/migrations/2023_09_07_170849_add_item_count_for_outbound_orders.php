<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void
    {
        // 增加 item_count 字段，用于统计出库单的所有商品数量， 并设置索引
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->unsignedInteger('item_count')
                ->default(0)
                ->comment('商品数量')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn('item_count');
        });
    }
};
