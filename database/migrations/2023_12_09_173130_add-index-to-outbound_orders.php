<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index(['warehouse_id', 'stock_sufficiency']);
        });
    }

    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['warehouse_id', 'stock_sufficiency']);
        });
    }
};
