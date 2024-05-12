<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RemoveExecptionCodeCheckFromRobotOrderJobTasks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("ALTER TABLE robot_order_job_tasks DROP CONSTRAINT IF EXISTS robot_order_job_tasks_execption_code_check;");
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            $table->string('execption_code')->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("ALTER TABLE robot_order_job_tasks ADD CONSTRAINT robot_order_job_tasks_execption_code_check CHECK (execption_code IN ('SHORT','TOTEFULL'));");
    }
}
