<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            // 添加 last_printed_at 字段 ，用于记录最后一次打印时间
            $table->timestamp('last_printed_at')->nullable()->comment('最后一次打印时间');
        });
    }

    public function down()
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('last_printed_at');
        });
    }
};
