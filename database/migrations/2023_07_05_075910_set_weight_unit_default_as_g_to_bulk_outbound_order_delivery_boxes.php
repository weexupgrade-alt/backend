<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            // 把 weight_unit 字段默认值改为 g
            $table->string('weight_unit', 255)->default('g')->change();
        });
    }

    public function down(): void
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            // 把 weight_unit 字段默认值改为 kg
            $table->string('weight_unit', 255)->default(null)->change();
        });
    }
};
