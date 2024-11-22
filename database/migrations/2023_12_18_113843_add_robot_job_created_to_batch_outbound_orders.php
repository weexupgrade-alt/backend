<?php
// phpcs:ignoreFile

use App\OutboundOrderPickingBatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRobotJobCreatedToBatchOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->boolean('robot_job_created')->default(false)->comment('机器人拣货作业是否创建');
        });

        // 判断已有批次是否创建作业
//        $batchOutboundOrders = OutboundOrderPickingBatch::query()
//            ->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_ROBOT)
//            ->get();
//
//        // 已创建机器人作业的批次 robot_job_created 更新为 true
//        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
//        foreach ($batchOutboundOrders as $batchOutboundOrder) {
//            if ($batchOutboundOrder->robotOrderJobs) {
//                $batchOutboundOrder->robot_job_created = true;
//                $batchOutboundOrder->save();
//            }
//        }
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
