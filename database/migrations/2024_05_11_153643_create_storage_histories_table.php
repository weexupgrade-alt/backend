<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('storage_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('container_id')->comment('储位id');
            $table->bigInteger('user_id')->comment('用户ID');
            $table->string('type');
            $table->dateTime('held_at');
            $table->dateTime('released_at')->nullable()->comment('释放时间');
            $table->string('source')->nullable()->comment('来源');
            $table->dateTime('last_paid_at')->nullable()->comment('上次付款时间');
            $table->dateTime('next_paid_at')->nullable()->comment('下次付款时间');
            $table->dateTime('last_executed_at')->nullable()->comment('上次执行时间');
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
            $table->timestamps();

            $table->index(['user_id', 'container_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('storage_histories');
        // 不用考虑回滚索引，应为整个表都被删除了
    }
};
