<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsRobotJobToWarehouseEntriesStocktake extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->boolean('is_robot_job')->default(false)->comment('是否是机器人作业');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->dropColumn('is_robot_job');
        });
    }
}
