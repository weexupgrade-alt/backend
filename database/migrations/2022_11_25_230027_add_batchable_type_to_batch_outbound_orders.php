<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->string('batchable_type')->nullable()->default(\App\OutboundOrder::class)->comment('批次类型,默认小包');
        });
    }

    public function down()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('batchable_type');
        });
    }
};
