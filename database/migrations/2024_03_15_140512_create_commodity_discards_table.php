<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCommodityDiscardsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('commodity_discards', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned();
            $table->bigInteger('commodity_id')->unsigned()->comment('商品id')->index();
            $table->integer('user_id')->comment('用户id')->index();
            $table->bigInteger('warehouse_id')->comment('仓库ID')->index();
            $table->integer('count')->comment('弃置数量');
            $table->integer('state')->default(0)->comment('状态,0-草稿, 1-确认, 2-完成, 3-作废');
            $table->string('remark')->default('')->comment('备注');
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
        Schema::dropIfExists('commodity_discards');
    }
}
