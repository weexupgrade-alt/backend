<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex('outbound_orders_warehouse_id_deleted_created_at_index');
            $table->index(['warehouse_id', 'user_id', 'deleted_at', 'created_at', 'shipping_channel_key'], 'outbound_orders_warehouse_id_deleted_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropIndex('outbound_orders_warehouse_id_deleted_created_at_index');
            $table->index(['warehouse_id', 'deleted_at', 'created_at', 'shipping_channel_key'], 'outbound_orders_warehouse_id_deleted_created_at_index');
        });
    }
};
