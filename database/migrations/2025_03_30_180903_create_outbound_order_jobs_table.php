<?php
// phpcs:ignoreFile

// 该数据表目前直接复制机器人拣货作业表「为后期和机器人拣货作业合并减少阻力」

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOutboundOrderJobsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('outbound_order_jobs', function (Blueprint $table) {
            $table->id();
            // 核心字段
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库ID');
            $table->unsignedBigInteger('admin_id')->index()->comment('操作人ID');
            $table->unsignedBigInteger('robot_id')->nullable()->index()->comment('执行机器人ID');
            $table->unsignedBigInteger('batch_id')->nullable()->index()->default(null)->comment('拣货批次ID');
            $table->unsignedBigInteger('tote_id')->nullable()->comment('料箱ID');

            // 状态相关字段
            $table->string('state')->default('CREATED')->comment('任务状态');
            $table->string('job_method')->comment('拣选方法');
            $table->date('job_date')->comment('请求时间');

            // 优先级相关
            $table->smallInteger('job_priority')->default(0)->comment('优先级');
            $table->string('job_priority_group')->nullable()->comment('优先级组');

            // 工作区域和特殊标识
            $table->string('next_work_area')->nullable()->comment('下一个工作区域');
            $table->boolean('single_unit')->nullable()->comment('单个单位拣选');

            // 料箱信息
            $table->string('tote_sn')->nullable()->index()->comment('料箱编号');
            $table->unsignedBigInteger('bin_id')->nullable()->index()->comment('料格id');
            $table->string('label_sn')->nullable()->index()->comment('料格编号');

            // 系统字段
            $table->timestamps();
            $table->softDeletes();

            // 特殊标识字段
            $table->boolean('is_new_hold')->default(false)->comment('是否新建暂停状态的作业:默认否');
            $table->string('robot_sn')->nullable()->index()->comment('执行机器人编号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('outbound_order_jobs');
    }
}
