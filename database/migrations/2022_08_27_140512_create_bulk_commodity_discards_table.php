<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBulkCommodityDiscardsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_commodity_discards', function (Blueprint $table) {
            $table->increments('id')->unsigned();
            $table->bigInteger('commodity_id')->unsigned()->comment('大宗商品id');
            $table->integer('user_id')->comment('用户id');
            $table->integer('warehouse_id')->comment('仓库ID');
            $table->integer('count')->comment('弃置数量');
            $table->integer('state')->default(0)->comment('状态,0-草稿, 1-确认, 2-完成, 3-作废');
            $table->integer('remark')->default('')->comment('备注');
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
        Schema::dropIfExists('bulk_commodity_discards');
    }
}
