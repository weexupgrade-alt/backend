<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddScanOrderColumnToRobotOrderJobTask extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            $table->bigInteger('scan_user_id')->nullable()->comment('扫描管理员ID');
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
            $table->dropColumn('scan_user_id');
        });
    }
}
