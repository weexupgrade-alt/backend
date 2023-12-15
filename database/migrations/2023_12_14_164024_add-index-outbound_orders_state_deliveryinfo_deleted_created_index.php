<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index(['warehouse_id', 'state', 'delivery_info', 'deleted_at', 'created_at']);
            $table->index(['warehouse_id', 'user_id', 'shipping_channel_key', 'deleted_at', 'created_at']);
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
            $table->dropIndex(['warehouse_id', 'state', 'delivery_info', 'deleted_at', 'created_at']);
            $table->dropIndex(['warehouse_id', 'user_id', 'shipping_channel_key', 'deleted_at', 'created_at']);
        });
    }
};
