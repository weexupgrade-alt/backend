<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehousesStorages extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouses_storages', function (Blueprint $table) {
            $table->id();
            $table->integer('container_id')->comment('储位id');
            $table->integer('commodity_id')->nullable()->comment('商品id');
            $table->timestamp('release_at')->nullable()->comment('释放时间');
            $table->integer('warehouse_id')->default(1)->comment('仓库id');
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
        Schema::dropIfExists('warehouses_storages');
    }
}
