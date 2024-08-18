<?php
// phpcs:ignoreFile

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
            $table->string('stock_apply_sn')->comment('备货单号，主键');
            $table->bigInteger('query_entry_id')->comment('备货单id');
            $table->bigInteger('user_id')->nullable()->comment('关联用户id');
            $table->bigInteger('commodity_id')->nullable()->comment('商品id');
            $table->string('cw_sku_code')->comment('合作仓商品编码');
            $table->integer('qty')->comment('商品数量');
            $table->timestamps();
            $table->softDeletes();
        });
        // 创建索引
        Schema::table('temu_query_entry_items', function (Blueprint $table) {
            $table->index('query_entry_id', 'temu_query_entry_items_query_entry_id_index');
            $table->index('stock_apply_sn', 'temu_query_entry_items_stock_apply_sn_index');
            $table->index('user_id', 'temu_query_entry_items_user_id_index');
            $table->index('commodity_id', 'temu_query_entry_items_commodity_id_index');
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
