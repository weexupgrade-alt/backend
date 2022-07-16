<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSourceidToWarehouseStorageCommodities extends Migration
{
    public function up()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->bigInteger('source_id')->unsigned()->nullable();
            if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, 'source_id')) {
                $table->index('source_id');
            }
        });
    }

    public function down()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropIndex(['source_id']);
            $table->dropColumn('source_id');
        });
    }
}
