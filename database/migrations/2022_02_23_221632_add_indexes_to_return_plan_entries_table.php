<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToReturnPlanEntriesTable extends Migration
{

    private static $indexList = ['warehouse_id', 'state'];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->index(['user_id', 'state']);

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
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'state']);

            foreach(static::$indexList as $indexBaseName) {
                $table->dropIndex([$indexBaseName]);
            }
        });
    }
}
