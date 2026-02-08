<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDailyTasksTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('daily_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary()->comment('主键ID');
            $table->unsignedBigInteger('admin_id')->comment('管理员ID');
            $table->string('type')->comment('任务类型');
            $table->string('state')->comment('任务状态');
            $table->string('file_url')->comment('文件地址');
            $table->text('verify_result')->comment('验证结果');
            $table->text('execute_result')->nullable()->comment('执行结果');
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
        Schema::dropIfExists('daily_tasks');
    }
}
