<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateInventoryLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('inventory_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('addQuantity')->default(0);
            $table->integer('deduceQuantity')->default(0);
            $table->integer('beforeQuantity');
            $table->integer('afterQuantity');
            $table->integer('containerId');
            $table->integer('commodityId');
            $table->string('storage_area')->index();
            //变更方式
            $table->string('changeMethod')->index();
            //备注
            $table->string('remark')->nullable();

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
        Schema::dropIfExists('inventory_logs');
    }
}
