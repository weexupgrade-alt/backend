<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuSkuMapsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_sku_maps', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->bigInteger('user_id')->comment('user_id');
            $table->jsonb('skus')->nullable()->comment('在temu售卖的至美通商品sku');
            $table->string('cw_custom_code')->comment('货主code');
            $table->string('cw_access_token')->comment('货主token');
            $table->timestamps();
            $table->softDeletes();
        });

        // 创建索引
        Schema::table('temu_sku_maps', function (Blueprint $table) {
            $table->index('user_id', 'temu_sku_maps_user_id_index');
            $table->index('cw_custom_code', 'temu_sku_maps_cw_custom_code_index');
            $table->index('cw_access_token', 'temu_sku_maps_cw_access_token_index');
            $table->index('skus', 'temu_sku_maps_skus_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_sku_maps');
    }
}
