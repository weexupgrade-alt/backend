<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->unsignedInteger('total_mounted_count')->default(0)->comment('商品总上架数量');
        });
    }

    public function down(): void
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->dropColumn('total_mounted_count');
        });
    }
};
