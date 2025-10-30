<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddResortBatchIdToHybridPickingOrderJobTasksTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('resort_batch_id')->nullable()->after('id')->index()->comment('二次分拣批次ID');
            $table->unsignedBigInteger('resort_user_id')->nullable()->index()->comment('二次分拣批次管理员ID');
            $table->dateTime('resorted_at')->nullable()->index()->comment('二次分拣时间');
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
            $table->dropColumn('resort_batch_id');
            $table->dropColumn('resort_user_id');
            $table->dropColumn('resorted_at');
        });
    }
}
