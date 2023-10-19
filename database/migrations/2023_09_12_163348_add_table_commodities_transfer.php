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
     * @deprecated 此表已废弃
     */
    public function up()
    {
        Schema::create('commodities_transfer', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('status', 255)->comment('状态（初始，完成，拒绝）');
            $table->string('type', 255)->comment('类型（ 大转小/小转大）');
            $table->bigInteger('warehouse_id')->comment('仓库ID');
            $table->bigInteger('source_id')->comment('来源ID');
            $table->bigInteger('to_id')->default(0)->comment('目标ID');
            $table->integer('count')->comment('数量');
            $table->string('reason', 255)->comment('拒绝原因');
            $table->bigInteger('user_id')->comment('用户ID');
            $table->softDeletes();
            $table->timestamps();
            $table->string('currency', 5)->comment('币种参数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('commodities_transfer');
    }
};
