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
        Schema::create('v2_warehouses_storages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('container_id')->comment('储位编号');
            $table->bigInteger('warehouse_id')->comment('仓库id');
            $table->string('data_type', 50)->comment('类型。小包/大宗/通用三种类型');
            $table->bigInteger('commodity_id')->nullable()->comment('产品id');
            $table->bigInteger('user_id')->nullable()->comment('用户id');
            $table->string('type')->nullable()->comment('类型，box（装箱批次），truck（卡车批次），transport_box（整装箱转运批次），transport_truck（整卡车转运批次）');
            $table->string('source')->nullable()->comment('来源，return_plan_entry（退仓计划），bulk_warehouse_entry（大宗头程上架），from_commodity（小包转大宗），scattered-put-away（零星上架）');
            $table->string('storage_area')->nullable()->comment('储位区域：rack-流通区，stack-密集区');
            $table->dateTime('release_at')->nullable()->comment('释放时间');
            $table->integer('maxcount')->nullable()->default(0)->comment('储位存放最大数量');
            $table->boolean('is_full')->nullable()->default(false)->comment('是否放满');
            $table->integer('lock_count')->nullable()->default(0)->comment('锁定数量');
            $table->bigInteger('take_batch_id')->unsigned()->nullable()->comment('指针，当前可拿最早批次');
            $table->dateTime('take_batch_time')->nullable()->comment("当前可拿最早批次上架时间");
            $table->bigInteger('numeric_container_id')->nullable()->comment('数字储位编号');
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
        Schema::dropIfExists('v2_warehouses_storages');
    }
};
