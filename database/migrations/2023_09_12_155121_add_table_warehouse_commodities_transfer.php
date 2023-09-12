<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTableWarehouseCommoditiesTransfer extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_commodities_transfer', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('status', 255)->comment('转移状态（初始，进行中，完成）');
            $table->bigInteger('warehouse_id')->comment('仓库ID');
            $table->bigInteger('commodity_id')->comment('商品ID');
            $table->string('from_storage_area', 255)->comment('来源储位区域');
            $table->string('to_storage_area', 255)->comment('目标储位区域');
            $table->bigInteger('user_id')->comment('用户ID');
            $table->string('source', 255)->comment('来源');
            $table->bigInteger('source_id')->comment('来源ID');
            $table->softDeletes();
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
        Schema::dropIfExists('warehouse_commodities_transfer');
    }
}
