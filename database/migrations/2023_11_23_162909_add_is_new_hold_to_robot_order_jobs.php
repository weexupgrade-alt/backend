<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsNewHoldToRobotOrderJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_order_jobs', function (Blueprint $table) {
            $table->boolean('is_new_hold')->default(false)->comment('是否新建暂停状态的作业:默认否');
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
