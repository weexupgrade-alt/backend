<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateWarehouseCommoditiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_commodities', function (Blueprint $table) {
            $table->increments('id');
            // 一个货柜只允许存储一种商品
            $table->integer('container_id')->unique();
            $table->integer('commodity_id')->unsigned();
            // 货架上商品数量
            $table->integer('count')->unsigned();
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
        Schema::dropIfExists('warehouse_commodities');
    }
}
