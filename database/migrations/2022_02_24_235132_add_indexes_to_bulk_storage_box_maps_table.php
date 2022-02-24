<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToBulkStorageBoxMapsTable extends Migration
{

    private static $tableName = 'bulk_storage_box_maps';

    private static $indexList = ['bulk_warehouse_entry_box_id', 'bulk_storage_box_id'];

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
            //删除复合索引
            $table->dropIndex(['bulk_storage_box_id', 'bulk_warehouse_entry_box_id']);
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

            $table->index(['bulk_storage_box_id', 'bulk_warehouse_entry_box_id']);
        });
    }
}
