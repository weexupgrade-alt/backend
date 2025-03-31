<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddHybridCompletedToOutboundOrderPickingBatchesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->boolean('hybrid_completed')->default(false)->comment('混合拣货是否完成');
            $table->boolean('hybrid_job_created')->default(false)->comment('混合拣货作业是否创建');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->dropColumn('hybrid_completed');
            $table->dropColumn('hybrid_job_created');
        });
    }
}
