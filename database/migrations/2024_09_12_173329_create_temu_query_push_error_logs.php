<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryPushErrorLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_push_error_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable()->comment('关联用户id');
            $table->string('push_type')->comment('推送类型');
            $table->text('host')->comment('推送地址');
            $table->text('origin_host')->comment('原始推送地址');
            $table->jsonb('append')->nullable()->comment('附加信息');
            $table->jsonb('request')->nullable()->comment('请求参数');
            $table->jsonb('response')->nullable()->comment('响应参数');
            $table->string('push_id')->nullable()->comment('推送id');
            $table->string('level')->nullable()->comment('日志级别');
            $table->string('state')->default('untreated')->comment('处理状态');
            $table->timestamps();
            $table->softDeletes();
        });

        // 创建索引
        Schema::table('temu_query_push_error_logs', function (Blueprint $table) {
            $table->index('user_id', 'temu_query_push_error_logs_user_id_index');
            $table->index('push_type', 'temu_query_push_error_logs_push_type_index');
            $table->index('push_id', 'temu_query_push_error_logs_push_id_index');
            $table->index('created_at', 'temu_query_push_error_logs_created_at_index');
            $table->index('updated_at', 'temu_query_push_error_logs_updated_at_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_push_error_logs');
    }
}
