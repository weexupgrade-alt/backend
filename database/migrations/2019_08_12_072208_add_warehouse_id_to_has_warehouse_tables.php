<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddWarehouseIdToHasWarehouseTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('return_orders', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1);
        });
        Schema::table('return_plan_entries', function (Blueprint $table) {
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
        Schema::table('commodities', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('return_orders', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
    }
}
