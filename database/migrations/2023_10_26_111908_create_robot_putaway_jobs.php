<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotPutawayJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_putaway_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id')->index()->comment('所属仓库编号');
            $table->unsignedBigInteger('admin_id')->index()->comment('操作人ID');
            $table->unsignedBigInteger('robot_id')->nullable()->comment('执行机器人ID');
            $table->unsignedBigInteger('tote_id')->comment('料箱ID');
            $table->unsignedBigInteger('stocktake_id')->comment('清点记录ID');
            $table->string('source_type')->comment('任务来源类型');
            $table->string('state')->comment('任务状态');
            $table->string('event_info')->nullable()->comment('关于事件的额外信息');
            $table->string('license_plate')->comment('许可证板');
            $table->string('error_message')->nullable()->comment('系统内部错误信息');
            $table->dateTime('job_date')->comment('请求时间');
            $table->tinyInteger('job_priority')->default(0)->comment('优先级');
            $table->string('job_station')->nullable()->comment('交付位置的站点');
            $table->string('job_robot')->nullable()->comment('机器人标识符');
            $table->string('order_sn')->nullable()->index()->comment('头程或出库订单号');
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
        Schema::dropIfExists('robot_putaway_jobs');
    }
}
