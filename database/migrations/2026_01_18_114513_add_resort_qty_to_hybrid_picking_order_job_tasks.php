<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddResortQtyToHybridPickingOrderJobTasks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            $table->unsignedInteger('resort_qty')->default(0)->comment('二次分拣数量');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            $table->dropColumn('resort_qty');
        });
    }
}
