<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2StorageHistories extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_storage_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->bigInteger('container_id')->index();
            $table->bigInteger('user_id');
            $table->string('type');
            $table->timestamp('held_at');
            $table->timestamp('released_at')->nullable()->comment('释放时间');
            $table->string('source')->nullable()->comment('来源');
            $table->timestamp('last_paid_at')->nullable()->comment('上次付款时间');
            $table->timestamp('next_paid_at')->nullable()->comment('下次付款时间');
            $table->timestamp('last_executed_at')->nullable()->comment('上次执行时间');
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
        Schema::dropIfExists('v2_storage_histories');
    }
}
