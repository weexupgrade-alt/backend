<?php
// phpcs:ignoreFile
// 该数据表目前直接复制机器人作业日志表「为后期和机器人拣货作业合并减少阻力」

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOutboundOrderJobEventLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('outbound_order_job_event_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('jobable_id')->index()->comment('关联任务/作业ID');
            $table->string('jobable_type')->index()->comment('关联任务/作业类型');

            $table->string('event_name')->comment('事件名称');
            $table->string('event_info')->nullable()->comment('事件信息');
            $table->string('request_id')->nullable()->comment('请求ID');
            $table->string('originator')->comment('事件发起方');
            $table->json('meta')->comment('元数据');
            $table->string('event_result')->nullable()->comment('事件结果');
            $table->boolean('is_exception')->default(false)->comment('是否异常');
            $table->string('exception_code')->nullable()->comment('异常代码');
            $table->string('exception_reason')->nullable()->comment('异常原因');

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
        Schema::dropIfExists('outbound_order_job_event_logs');
    }
}
