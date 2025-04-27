<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateThirdPartyShopCommodityMaps extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('third_party_shop_commodity_maps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('至美通用户 ID');
            $table->unsignedBigInteger('third_party_shop_info_id')->comment('第三方店铺信息 ID');
            $table->unsignedBigInteger('third_party_product_id')->comment('第三方商品 ID');
            $table->unsignedBigInteger('third_party_sku_id')->comment('第三方 SKU ID');
            $table->string('third_party_seller_sku')->nullable()->comment('第三方 SKU 名称');
            $table->jsonb('third_party_sku_info')->nullable()->comment('第三方 SKU 信息');
            $table->unsignedBigInteger('local_sku_id')->comment('本地 SKU ID');
            $table->string('local_seller_sku')->comment('本地 SKU 名称');
            $table->string('platform')->comment('第三方店铺类型: TIKTOK');
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('third_party_shop_commodity_maps', function (Blueprint $table) {
            $table->index('user_id', 'third_party_shop_commodity_maps_user_id_index');
            $table->index('third_party_shop_info_id', 'third_party_shop_commodity_maps_third_party_shop_info_id_index');
            $table->index('third_party_product_id', 'third_party_shop_commodity_maps_third_party_product_id_index');
            $table->index('third_party_sku_id', 'third_party_shop_commodity_maps_third_party_sku_id_index');
            $table->index('local_sku_id', 'third_party_shop_commodity_maps_local_sku_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('third_party_shop_commodity_maps');
    }
}
