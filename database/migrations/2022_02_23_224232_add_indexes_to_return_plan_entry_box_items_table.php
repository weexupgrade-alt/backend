<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToReturnPlanEntryBoxItemsTable extends Migration
{

    private static $tableName = 'return_plan_entry_box_items';

    private static $indexList = ['box_id', 'commodity_id'];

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
