<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddChargeManageChargeableClassCurrencyField extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouses_put_commodity_batch', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('return_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('charge_details', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('charge_schedules', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouses_put_commodity_batch', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('return_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('truck_delivery_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('charge_details', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('charge_schedules', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
}
