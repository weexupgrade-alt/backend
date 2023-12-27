<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOutboundSortedColumnToRobotOrderJobTask extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            $table->boolean('order_completed')->default(false)->comment('对应出库单是否已经分拣完成');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            //
        });
    }
}
