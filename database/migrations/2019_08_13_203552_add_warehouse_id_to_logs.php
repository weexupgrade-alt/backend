<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddWarehouseIdToLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });

        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });

        Schema::table('bulk_commodity_discard_records', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });

        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });

        Schema::table('bulk_commodity_discard_records', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
    }
}
