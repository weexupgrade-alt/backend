<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateThirdPartyShopInfos extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('third_party_shop_infos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('至美通用户 ID');
            $table->string('shop_id')->nullable()->comment('第三方店铺 ID');
            $table->string('shop_name')->nullable()->comment('第三方店铺名称');
            $table->string('platform')->comment('第三方店铺类型: TIKTOK');
            $table->jsonb('tk_warehouse_map')->nullable()->comment('tk仓库映射');
            $table->text('shop_access_token')->nullable()->comment('第三方店铺访问令牌');
            $table->text('shop_refresh_token')->nullable()->comment('第三方店铺刷新令牌');
            $table->integer('access_token_expire_in')->nullable()->comment('第三方店铺令牌过期时间');
            $table->integer('refresh_token_expire_in')->nullable()->comment('第三方店铺刷新令牌过期时间');
            $table->text('tk_shop_cipher')->nullable()->comment('tk店铺密钥');
            $table->text('tk_shop_code')->nullable()->comment('tk店铺编码');
            $table->string('tk_seller_base_region')->nullable()->comment('tk卖家注册地区');
            $table->text('tk_open_id')->nullable()->comment('tk店铺开放平台 ID');
            $table->text('tk_seller_name')->nullable()->comment('tk卖家名称');
            $table->string('tk_user_type')->nullable()->comment('tk用户类型');
            $table->jsonb('tk_granted_scopes')->nullable()->comment('tk授权范围');
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('third_party_shop_infos', function (Blueprint $table) {
            $table->index('user_id', 'third_party_shop_infos_user_id_index');
            $table->index('shop_id', 'third_party_shop_infos_shop_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('third_party_shop_infos');
    }
}
