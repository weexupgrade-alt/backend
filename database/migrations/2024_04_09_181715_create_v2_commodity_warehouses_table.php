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
        Schema::create('v2_commodity_warehouses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型。小包/大宗/通用三种类型');
            $table->bigInteger('commodity_id')->comment('产品id');
            $table->bigInteger('warehouse_id')->comment('仓库id');
            $table->integer('total_mounted_count')->nullable()->default(0)->comment('对应仓库下的剩余总库存数');
            $table->integer('sorting_count')->default(0)->comment('对应仓库下的总锁定库存数');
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
        Schema::dropIfExists('v2_commodity_warehouses');
    }
};
