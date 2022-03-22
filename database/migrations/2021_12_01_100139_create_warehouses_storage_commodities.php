<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehousesStorageCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouses_storage_commodities', function (Blueprint $table) {
            $table->id();
            $table->integer('container_id')->comment('储位id');
            $table->integer('count')->comment('数量');
            $table->timestamp('put_on_at')->comment('上架时间');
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
        Schema::dropIfExists('warehouses_storage_commodities');
    }
}
