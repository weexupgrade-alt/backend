<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeExecptionCodeToExceptionCodeInHybridPicking extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            if (Schema::hasColumn('hybrid_picking_order_job_tasks', 'execption_code')) {
                $table->renameColumn('execption_code', 'exception_code');
            }

            if (Schema::hasColumn('hybrid_picking_order_job_tasks', 'execption_reason')) {
                $table->renameColumn('execption_reason', 'exception_reason');
            }
        });

        Schema::table('hybrid_picking_order_job_pickings', function (Blueprint $table) {
            if (Schema::hasColumn('hybrid_picking_order_job_pickings', 'execption_code')) {
                $table->renameColumn('execption_code', 'exception_code');
            }

            if (Schema::hasColumn('hybrid_picking_order_job_pickings', 'execption_reason')) {
                $table->renameColumn('execption_reason', 'exception_reason');
            }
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
            if (Schema::hasColumn('hybrid_picking_order_job_tasks', 'exception_code')) {
                $table->renameColumn('exception_code', 'execption_code');
            }

            if (Schema::hasColumn('hybrid_picking_order_job_tasks', 'exception_reason')) {
                $table->renameColumn('exception_reason', 'execption_reason');
            }
        });

        Schema::table('hybrid_picking_order_job_pickings', function (Blueprint $table) {
            if (Schema::hasColumn('hybrid_picking_order_job_pickings', 'exception_code')) {
                $table->renameColumn('exception_code', 'execption_code');
            }

            if (Schema::hasColumn('hybrid_picking_order_job_pickings', 'exception_reason')) {
                $table->renameColumn('exception_reason', 'execption_reason');
            }
        });
    }
}
