<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsRobotSortCompleteToBatchOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->boolean('robot_completed')->default(false)->comment('机器人拣货是否完成');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            //
        });
    }
}
