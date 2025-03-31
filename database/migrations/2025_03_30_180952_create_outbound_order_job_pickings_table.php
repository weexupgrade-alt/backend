<?php
// phpcs:ignoreFile
// 该数据表目前直接复制机器人拣货作业子任务拣选记录表「为后期和机器人拣货作业合并减少阻力」

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOutboundOrderJobPickingsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('outbound_order_job_pickings', function (Blueprint $table) {
            $table->id();
            // 核心关联字段
            $table->unsignedBigInteger('job_id')->index()->comment('关联作业ID');
            $table->unsignedBigInteger('task_id')->index()->comment('子任务ID');
            $table->unsignedBigInteger('eventlog_id')->index()->comment('事件日志ID');

            // 容器相关字段
            $table->unsignedBigInteger('tote_id')->nullable()->index()->comment('料箱ID');
            $table->string('tote_sn')->nullable()->index()->comment('料箱编号');
            $table->unsignedBigInteger('bin_id')->nullable()->index()->comment('料格id');
            $table->string('label_sn')->nullable()->comment('料格编号');

            // 数量相关字段
            $table->integer('task_qty')->nullable()->comment('任务数量');
            $table->integer('exec_qty')->nullable()->comment('拣选数量');

            // 执行信息字段
            $table->string('exec_user')->nullable()->comment('完成任务的用户');
            $table->timestamp('exec_date')->nullable()->precision(0)->comment('完成的日期');
            $table->string('exec_robot')->nullable()->comment('完成任务的机器人');
            $table->string('task_location')->comment('仓库位置');

            // 异常信息
            $table->string('execption_code')->nullable()->comment('拣选异常代码');
            $table->string('execption_reason')->nullable()->comment('CODE为SHORT时额外参数');

            // 时间戳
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
        Schema::dropIfExists('outbound_order_job_pickings');
    }
}
