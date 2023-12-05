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
        Schema::create('warehouse_entries_stocktake_item', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('stocktake_id')->comment('主表id');
            $table->bigInteger('commodity_id')->comment('商品id');
            $table->bigInteger('warehouse_id')->comment('仓库id');
            $table->integer('count')->comment('清点/上架数量');
            $table->integer('unqualified_count')->comment('不合格数量');
            $table->integer('put_item_count')->comment('已上架数量');
            $table->integer('entry_max_count')->comment('可上架商品最大数量');
            $table->bigInteger('user_id')->comment('用户ID');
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
        Schema::dropIfExists('warehouse_entries_stocktake_item');
    }
};
