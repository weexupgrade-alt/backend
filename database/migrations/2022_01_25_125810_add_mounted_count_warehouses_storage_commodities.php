<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMountedCountWarehousesStorageCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->integer('mounted_count')->default(0)->comment('原始上架库存数');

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
            $table->dropColumn('mounted_count');
        });
    }
}
