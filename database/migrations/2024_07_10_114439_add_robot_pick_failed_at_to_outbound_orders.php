<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRobotPickFailedAtToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->timestamp('robot_pick_failed_at')->index()->nullable()->comment('机器人拣货失败时间');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn('robot_pick_failed_at');
        });
    }
    /**
     * 目前系统内所有的时间字段都不带时区
      SET statement_timeout=0;
      ALTER TABLE outbound_orders ALTER robot_pick_failed_at TYPE timestamp USING robot_pick_failed_at AT TIME ZONE 'UTC+8';
     */
}
