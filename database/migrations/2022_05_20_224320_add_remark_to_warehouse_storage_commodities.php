<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRemarkToWarehouseStorageCommodities extends Migration
{
    public function up()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->string('remark')->nullable();
        });
    }

    public function down()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropColumn('remark');
        });
    }
}
