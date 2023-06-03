<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            // 添加状态字段
            $table->string('bulk_print_state')->nullable()->comment('批量打印状态');
            // 错误说明
            $table->string('bulk_print_error', 1024)->nullable()->comment('批量打印错误说明');
        });
    }

    public function down(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('bulk_print_state');
            $table->dropColumn('bulk_print_error');
        });
    }
};
