<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnsAndIndexesToBulkStorageBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    private static $tableName = 'bulk_storage_box_items';
    private static $indexList = ['storage_batch_id'];


    public function up()
    {
        Schema::table(static::$tableName, function (Blueprint $table) {
            $table->bigInteger('storage_batch_id')->unsigned()->nullable()->comment('操作批次id');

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

            $table->dropColumn('storage_batch_id');
        });
    }
}
