<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnsAndIndexesToChargeDetails extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    private static $tableName = 'charge_details';
    private static $indexList = ['charge_schedules_id', 'user_id'];


    public function up()
    {
        Schema::table(static::$tableName, function (Blueprint $table) {
            $table->bigInteger('charge_schedules_id')->unsigned()->nullable()->comment('关联的扣费计划id');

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
            
            $table->dropColumn('charge_schedules_id');
        });
    }
}
