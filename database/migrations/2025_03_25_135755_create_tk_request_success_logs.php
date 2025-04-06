<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTkRequestSuccessLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tk_request_success_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('用户ID');
            $table->string('request_type')->comment('请求类型');
            $table->jsonb('shop_info')->comment('店铺信息');
            $table->jsonb('request')->comment('请求数据');
            $table->jsonb('response')->comment('响应数据');
            $table->string('method')->comment('请求方法');
            $table->jsonb('append')->comment('附加信息');
            $table->string('request_id')->comment('请求唯一标识');
            $table->text('host')->comment('请求主机');
            $table->text('origin_host')->comment('来源主机');
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['user_id','request_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tk_request_success_logs');
    }
}
