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
        Schema::create('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型。小包/大宗/通用三种类型');
            $table->string('commodity_type')->nullable()->comment('产品类型');
            $table->bigInteger('commodity_id')->comment('产品id');
            $table->bigInteger('warehouse_id')->nullable()->comment('仓库id');
            $table->bigInteger('container_id')->nullable()->comment('储位编号');
            $table->bigInteger('storage_batch_id')->nullable()->comment('批次表id');
            $table->bigInteger('box_id')->nullable()->comment('储位箱子表id');
            $table->integer('count')->comment('上架的总数');
            $table->integer('mounted_count')->comment('剩余库存数');
            $table->dateTime('put_on_at')->nullable()->comment('上架时间');
            $table->string('storage_area')->nullable()->comment('区域，rack（流通区），stack（密集区）');
            $table->dateTime('released_at')->nullable()->comment('释放时间');
            $table->dateTime('last_paid_at')->nullable()->comment('最后支付时间');
            $table->dateTime('last_executed_at')->nullable()->comment('下次执行时间');
            $table->dateTime('next_paid_at')->nullable()->comment('下次支付时间');
            $table->string('source')->nullable()->comment('来源');
            $table->bigInteger('source_id')->nullable()->comment('来源id');
            $table->bigInteger('user_id')->nullable()->comment('用户id');
            $table->string('currency', 50)->nullable()->comment('币种参数');
            $table->string('remark')->nullable()->comment('备注');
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
        Schema::dropIfExists('v2_warehouses_storage_box_commodities');
    }
};
