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
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->index(['commodity_id', 'storage_batch_id', 'commodity_type', 'warehouse_id']);
        });
        Schema::table('storage_histories', function (Blueprint $table) {
            $table->index(['container_id']);
        });
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->index(['container_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->dropIndex(['commodity_id', 'storage_batch_id', 'commodity_type', 'warehouse_id']);
        });
        Schema::table('storage_histories', function (Blueprint $table) {
            $table->dropIndex(['container_id']);
        });
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->dropIndex(['container_id']);
        });
    }
};
