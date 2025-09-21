<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSfPushErrorLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sf_push_error_logs', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->unsignedBigInteger('user_id')->nullable()->comment('关联用户id');
            $table->string('sf_company_code', 255)->nullable()->comment('顺丰货主code');
            $table->string('push_type', 255)->comment('推送类型');
            $table->text('host')->comment('推送地址');
            $table->text('origin_host')->comment('原始推送地址');
            $table->jsonb('append')->nullable()->comment('附加信息');
            $table->jsonb('request')->nullable()->comment('请求参数');
            $table->jsonb('response')->nullable()->comment('响应参数');
            $table->text('request_xml')->nullable()->comment('请求xml');
            $table->string('push_id', 255)->nullable()->comment('推送id');
            $table->string('level', 255)->nullable()->comment('日志级别');
            $table->string('state', 255)->default('untreated')->comment('处理状态');
            $table->integer('retry_times')->default(0)->comment('重试次数');
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('sf_push_error_logs', function (Blueprint $table) {
            $table->index('user_id', 'sf_push_error_logs_user_id_index');
            $table->index('sf_company_code', 'sf_push_error_logs_sf_company_code_index');
            $table->index('push_type', 'sf_push_error_logs_push_type_index');
            $table->index('push_id', 'sf_push_error_logs_push_id_index');
            $table->index('created_at', 'sf_push_error_logs_created_at_index');
            $table->index('updated_at', 'sf_push_error_logs_updated_at_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('sf_push_error_logs');
    }
}
