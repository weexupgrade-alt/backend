<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->unsignedBigInteger('admin_id')->index()->comment('操作人ID');
            $table->unsignedBigInteger('robot_id')->index()->comment('执行机器人ID');
            $table->unsignedBigInteger('tote_id')->index()->comment('料箱ID');
            $table->date('request_time')->comment('请求时间');
            $table->enum('job_type', ['entry','outbound','transfer'])->comment('任务类型');
            $table->enum('status', ['waiting_accept','picking_tote','processing','holding','completed','canceled'])->comment('任务状态');
            $table->tinyInteger('priority')->comment('优先级');
            $table->boolean('single_unit')->comment('是否单独作业');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('robot_jobs');
    }
}
