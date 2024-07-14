<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->decimal('weight', 8, 2)->default(0)->comment('重量');
            $table->decimal('length', 8, 2)->default(0)->comment('长');
            $table->decimal('width', 8, 2)->default(0)->comment('宽');
            $table->decimal('height', 8, 2)->default(0)->comment('高');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('weight');
            $table->dropColumn('length');
            $table->dropColumn('width');
            $table->dropColumn('height');
        });
    }
};
