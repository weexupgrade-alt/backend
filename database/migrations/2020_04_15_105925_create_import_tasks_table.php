<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateImportTasksTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('import_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table
                ->unsignedTinyInteger('status')
                ->index()
                ->comment('状态 0-未开始 1-已开始 2-处理完成');
            $table->string('file_path')->comment('处理文件路径');
            $table->string('type')->comment('任务类型');
            $table->text('terminate_message')->comment('任务终止消息')->nullable();
            $table->timestamp('started_at')->comment('开始时间')->nullable();
            $table->timestamp('ended_at')->comment('结束时间')->nullable();
            $table->json('params')->comment('任务参数')->nullable();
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
        Schema::dropIfExists('import_tasks');
    }
}
