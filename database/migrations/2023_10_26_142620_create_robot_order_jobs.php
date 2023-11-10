<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotOrderJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_order_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->unsignedBigInteger('admin_id')->index()->comment('操作人ID');
            $table->unsignedBigInteger('robot_id')->nullable()->index()->comment('执行机器人ID');
            $table->bigInteger('batch_id')->unsigned()->nullable()->index()->default(null)->comment('拣货批次ID');
            $table->unsignedBigInteger('tote_id')->nullable()->comment('料箱ID');
            $table->enum('state', ['CREATED','SENDING','REJECT','PROCESSING','HOLDING','HOLD','HELD_RELEASING','COMPLETED','FAILED','CANCELING_FROM_HOLD','CANCELING_FROM_PROCESSING','CANCELED','UPDATING'])->comment('任务状态');
            $table->enum('job_method', ['STANDARD','SINGLE'])->comment('拣选方法');
            $table->date('job_date')->comment('请求时间');
            $table->tinyInteger('job_priority')->default(0)->comment('优先级');
            $table->string('job_priority_group')->nullable()->comment('优先级组');
            $table->string('next_work_area')->nullable()->comment('下一个工作区域');
            $table->boolean('single_unit')->nullable()->comment('单个单位拣选');
            $table->string('tote_sn')->nullable()->comment('托盘号');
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
        Schema::dropIfExists('robot_order_jobs');
    }
}
