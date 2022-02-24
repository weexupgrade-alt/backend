<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToBulkWarehouseStoragesTable extends Migration
{

    private static $tableName = 'bulk_warehouse_storages';

    private static $indexList = ['warehouse_id', 'numeric_container_id', 'source'];

    /**
     * Run the migrations.
     *
     * @return void
     */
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
