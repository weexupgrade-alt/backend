<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTkPullOrderLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tk_pull_order_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tk_pull_order_user_config_id')->nullable()->comment('TK拉取订单用户配置 ID');
            $table->unsignedBigInteger('user_id')->nullable()->comment('至美通用户 ID');
            $table->string('batch_no')->nullable()->comment('批次号');
            $table->integer('pull_time_start')->nullable()->comment('拉取开始时间 包含');
            $table->integer('pull_time_end')->nullable()->comment('拉取结束时间 不包含');
            $table->string('pull_status')->nullable()->comment('拉取状态: SUCCESS|FAIL');
            $table->text('pull_error_message')->nullable()->comment('拉取错误信息');
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('tk_pull_order_logs', function (Blueprint $table) {
            $table->index('tk_pull_order_user_config_id', 'tk_pull_order_logs_user_config_id_index');
            $table->index('user_id', 'tk_pull_order_logs_user_id_index');
            $table->index('pull_status', 'tk_pull_order_logs_pull_status_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tk_pull_order_logs');
    }
}
