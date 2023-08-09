<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_warehouse_inventory_logs', function (Blueprint $table) {
            $table->index('commodity_id');
            $table->index('user_id');
            $table->index('created_at');
            $table->index('updated_at');
            $table->index('event');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropIndex('bulk_warehouse_inventory_logs_commodity_id_index');
            $table->dropIndex('bulk_warehouse_inventory_logs_user_id_index');
            $table->dropIndex('bulk_warehouse_inventory_logs_created_at_index');
            $table->dropIndex('bulk_warehouse_inventory_logs_updated_at_index');
            $table->dropIndex('bulk_warehouse_inventory_logs_event_index');
        });
    }
};
