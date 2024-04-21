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
        Schema::create('v2_warehouses_storage_boxes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型。小包/大宗/通用三种类型');
            $table->bigInteger('container_id')->comment('储位id');
            $table->string('tracking_no')->comment('追踪号');
            $table->string('boxId')->nullable()->comment('箱子id');
            $table->string('storage_area')->nullable()->comment('区域，rack（流通区），stack（密集区）');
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
        Schema::dropIfExists('v2_warehouses_storage_boxes');
    }
};
