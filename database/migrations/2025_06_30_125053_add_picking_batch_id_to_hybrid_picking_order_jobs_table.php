<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPickingBatchIdToHybridPickingOrderJobsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_jobs', function (Blueprint $table) {
            $table->bigInteger('picking_batch_id')->nullable()->index()->comment('拣货批次单ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('hybrid_picking_order_jobs', function (Blueprint $table) {
            $table->dropColumn('picking_batch_id');
        });
    }
}
