<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryDeliveryFeeCalcs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_delivery_fee_calcs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->string('cw_provider_code')->comment('服务商code');
            $table->string('cw_provider_name')->comment('服务商名称');
            $table->string('cw_custom_code')->comment('认证仓的货主 code');
            $table->string('platform')->comment('平台，默认 Temu');
            $table->string('region_code')->comment('目的区域二字码');
            $table->string('state_name')->nullable()->comment('目的地州或省');
            $table->string('city_name')->nullable()->comment('目的地城市');
            $table->string('post_code')->comment('邮编');
            $table->string('batch_group_id')->comment('批次组Id');
            $table->jsonb('batch_order_info_list')->comment('批次订单信息');
            $table->jsonb('fee_list')->nullable()->comment('所有批单计算结果');
            // 公共参数
            $table->string('cw_access_token')->nullable();
            $table->string('cw_app_key')->nullable();
            $table->string('interface_type')->nullable();
            $table->string('source_app_key')->nullable();
            $table->string('target_app_key')->nullable();
            $table->string('scene_id')->nullable();
            $table->string('sign')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('temu_query_delivery_fee_calcs', function (Blueprint $table) {
            $table->index('batch_group_id','temu_query_delivery_fee_calcs_batch_group_id_index');
            $table->index('user_id','temu_query_delivery_fee_calcs_user_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_delivery_fee_calcs');
    }
}
