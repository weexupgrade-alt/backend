<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index(['order_type', 'warehouse_id', 'deleted_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['order_type', 'warehouse_id', 'deleted_at', 'created_at']);
        });
    }
};
