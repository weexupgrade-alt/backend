<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddIndexToWarehouseStorages extends Migration
{
    private static $indexList = ['commodity_id'];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            foreach(static::$indexList as $indexBaseName) {
                if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, $indexBaseName)) {
                    $table->index($indexBaseName);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            foreach(static::$indexList as $indexBaseName) {
                $table->dropIndex([$indexBaseName]);
            }
        });
    }
}
