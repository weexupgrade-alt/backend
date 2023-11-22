<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRobotEventLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('robot_event_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('jobable_id')->index()->comment('关联任务/子任务ID');
            $table->string('jobable_type')->comment('关联任务/子任务类型');
            $table->string('event_name')->comment('事件名称');
            $table->string('event_info')->nullable()->comment('事件信息');
            $table->string('request_id')->nullable()->comment('请求ID');
            $table->enum('originator',['ZIPTO','LOCUS'])->comment('事件发起方');
            $table->json('meta');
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
        Schema::dropIfExists('robot_event_logs');
    }
}
