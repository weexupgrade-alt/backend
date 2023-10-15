<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotJobTasks extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_job_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->index()->comment('关联作业ID');
            $table->unsignedBigInteger('tote_id')->index()->comment('料箱ID');
            $table->unsignedBigInteger('bin_id')->index()->comment('料箱格ID');
            $table->unsignedBigInteger('user_id')->index()->comment('所属用户ID');
            $table->enum('status', ['waiting','processing','holding','completed','canceled'])->comment('任务状态');
            $table->unsignedBigInteger('orderable_id')->index()->comment('关联订单ID');
            $table->string('orderable_type')->index()->comment('关联订单类型');
            $table->string('barcode')->index()->comment('商品条码');
            $table->unsignedInteger('count')->comment('商品数量');
            $table->decimal('commodity_length', 10, 2)->comment('商品长');
            $table->decimal('commodity_width', 10, 2)->comment('商品宽');
            $table->decimal('commodity_height', 10, 2)->comment('商品高');
            $table->dateTime('request_time')->nullable()->comment('请求时间');
            $table->dateTime('complete_time')->nullable()->comment('完成时间');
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
        Schema::dropIfExists('robot_job_tasks');
    }
}
