<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('migration_label_image_url_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('object_id')->comment('改动对应项目的oss id，出库单这里是订单id， 异步任务表存的是异步任务表id');
            $table->string('order_id')->nullable()->comment('订单编号，异步任务这里为null');
            $table->bigInteger('box_id')->nullable()->comment('出库单箱子id，不是从箱子内改的label oss 的话，此处为null');
            $table->string('type')->comment('操作类型，box,order,backend_task');
            $table->string('old_label_image_url')->comment('旧的label图片oss url');
            $table->string('new_label_image_url')->comment('新的label图片oss url');
            $table->softDeletes();
            $table->timestamps();

            $table->index('created_at');
            $table->index('object_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('migration_label_image_url_logs');
    }
};
// @codingStandardsIgnoreEnd
