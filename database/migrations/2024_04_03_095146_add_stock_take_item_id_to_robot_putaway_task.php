<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddStockTakeItemIdToRobotPutawayTask extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_putaway_job_tasks', function (Blueprint $table) {
            $table->string('stocktake_item_id')->nullable()->comment('清点批次物品ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('robot_putaway_job_tasks', function (Blueprint $table) {
            $table->dropColumn('stocktake_item_id');
        });
    }
}
