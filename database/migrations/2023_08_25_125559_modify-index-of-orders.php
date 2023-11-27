<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void
    {
        // 给 outbound_orders 表添加 "state","warehouse_id","deleted_at" 三个字段的联合索引，同时删除state字段的单索引
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex('outbound_orders_state_index');
            $table->index(['state', 'warehouse_id', 'deleted_at']);
        });

        // 给 bulk_outbound_orders 添加 "state", type,warehouse_id, deleted_at, created_at 四个字段的联合索引，同时删除state字段的单索引
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropIndex('bulk_outbound_orders_state_index');
            $table->index(['state', 'type', 'warehouse_id', 'deleted_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex('outbound_orders_state_warehouse_id_deleted_at_index');
            $table->index('state');
        });

        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropIndex('bulk_outbound_orders_state_type_warehouse_id_deleted_at_created_at_index');
            $table->index('state');
        });
    }
};
