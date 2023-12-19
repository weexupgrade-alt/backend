<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotOrderJobPicks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_order_job_picks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->index()->comment('作业ID');
            $table->unsignedBigInteger('task_id')->index()->comment('子任务ID');
            $table->unsignedBigInteger('eventlog_id')->index()->comment('回调日志id');
            $table->unsignedBigInteger('tote_id')->nullable()->index()->comment('料箱ID');
            $table->string('tote_sn')->nullable()->index()->comment('料箱编号');
            $table->unsignedBigInteger('bin_id')->nullable()->index()->comment('料格id');
            $table->string('label_sn')->index()->nullable()->comment('料格编号');
            $table->unsignedInteger('task_qty')->nullable()->comment('任务数量');
            $table->unsignedInteger('exec_qty')->nullable()->comment('拣选数量');
            $table->string('exec_user')->nullable()->comment('完成任务的用户');
            $table->dateTime('exec_date')->nullable()->comment('完成的日期');
            $table->string('exec_robot')->nullable()->comment('完成任务的机器人');
            $table->string('task_location')->comment('仓库位置');
            $table->string('execption_code')->nullable()->comment('拣选异常代码');
            $table->string('execption_reason')->nullable()->comment('CODE为SHORT时额外参数');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('robot_order_job_picks');
    }
}
