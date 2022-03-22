<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToWarehousesStorages extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    private static $tableName = 'warehouses_storages';
    private static $indexList = ['container_id', 'warehouse_id'];


    public function up()
    {
        Schema::table(static::$tableName, function (Blueprint $table) {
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
        Schema::table(static::$tableName, function (Blueprint $table) {
            foreach(static::$indexList as $indexBaseName) {
                $table->dropIndex([$indexBaseName]);
            }
        });
    }
}
