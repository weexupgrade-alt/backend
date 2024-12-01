<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CommodityWarehousesAddStorageArea extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->string('storage_area')->default('')->comment('区域类型（流通区【rack】，密集区【stack】）');
            $table->index(['storage_area', 'commodity_id', 'warehouse_id'], 'commodity_warehouses_storage_area_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodity_warehouses', function (Blueprint $table) {
            $table->dropColumn(['storage_area']);
            $table->dropIndex('commodity_warehouses_storage_area_id_index');
        });
    }
}
