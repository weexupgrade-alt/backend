<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRobotSnToRobotOrderJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_order_jobs', function (Blueprint $table) {
            $table->string('robot_sn')->nullable()->index()->comment('执行机器人编号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('robot_order_jobs', function (Blueprint $table) {
            //
        });
    }
}
