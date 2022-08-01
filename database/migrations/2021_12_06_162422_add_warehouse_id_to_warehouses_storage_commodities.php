<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWarehouseIdToWarehousesStorageCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->integer('warehouse_id')->default(1)->comment('仓库id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
    }
}
