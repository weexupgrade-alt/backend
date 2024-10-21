<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("set statement_timeout=0;");
        DB::statement("DROP INDEX IF EXISTS public.outbound_orders_warehouse_id_stock_sufficiency_index;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index(['order_type', 'warehouse_id', 'deleted_at', 'created_at']);
            $table->index(['warehouse_id', 'stock_sufficiency', 'user_id'], 'outbound_orders_warehouse_id_stock_sufficiency_index');
            $table->index(['is_transport']);
        });
    }

    public function down(): void
    {
        DB::statement("set statement_timeout=0;");
        DB::statement("DROP INDEX IF EXISTS public.outbound_orders_warehouse_id_stock_sufficiency_index;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex(['order_type', 'warehouse_id', 'deleted_at', 'created_at']);
            $table->index(['warehouse_id', 'stock_sufficiency'], 'outbound_orders_warehouse_id_stock_sufficiency_index');
            $table->dropIndex(['is_transport']);
        });
    }
};
