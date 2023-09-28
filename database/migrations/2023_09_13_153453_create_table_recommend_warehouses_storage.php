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
        Schema::create('recommend_warehouses_storage', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('source_id')->comment('来源id');
            $table->string('source_type', 255)->comment('来源类型');
            $table->bigInteger('warehouse_id')->comment('仓库id');
            $table->bigInteger('commodity_id')->comment('商品id');
            $table->bigInteger('container_id')->comment('储位编号');
            $table->string('storage_area')->comment('储位区域类型');
            $table->integer('maxcount')->default(0)->comment('储位最大数量');
            $table->integer('can_count')->default(0)->comment('储位可存放数量');
            $table->bigInteger('user_id')->comment('操作用户ID');
            $table->bigInteger('warehouses_storages_id')->default(0)->comment('储位id');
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
        Schema::dropIfExists('recommend_warehouses_storage');
    }
};
