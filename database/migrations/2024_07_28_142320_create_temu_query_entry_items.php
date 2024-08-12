<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryEntryItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_entry_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('stock_apply_sn')->index()->comment('备货单号，主键');
            $table->bigInteger('query_entry_id')->index()->comment('备货单id');
            $table->string('cw_sku_code')->comment('合作仓商品编码');
            $table->integer('qty')->comment('商品数量');
            $table->bigInteger('commodity_id')->nullable()->comment('商品id');
            $table->bigInteger('user_id')->nullable()->comment('关联用户id');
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
        Schema::dropIfExists('temu_query_entry_items');
    }
}
