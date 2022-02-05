<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 新仓租涉及到的两个表，添加雪花id
 */
class AddSnowfloakIdToCharge20 extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('container_id')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->unsigned()->change();
            $table->bigInteger('container_id')->unsigned()->change();
            $table->bigInteger('warehouse_id')->unsigned()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
