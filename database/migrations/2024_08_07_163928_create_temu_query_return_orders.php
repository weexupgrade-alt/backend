<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryReturnOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_return_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('state')->comment('退货单跟进状态');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->string('return_orderable_type')->nullable()->comment('关联订单类型');
            $table->bigInteger('return_orderable_id')->nullable()->comment('关联订单id');
            $table->string('cw_provider_code')->comment('服务商code');
            $table->string('cw_provider_name')->comment('服务商名称');
            $table->string('cw_custom_code')->comment('认证仓的货主 code');
            $table->string('platform')->comment('平台，默认 Temu');
            $table->string('return_order_no')->comment('temu 退货入库单号');
            $table->string('cw_warehouse_code')->nullable()->comment('合作仓仓库的代码');
            $table->string('logistics_provider_name')->comment('买家退货运单物流服务商名称');
            $table->string('waybill_sn')->comment('买家退货物流运单号');
            $table->jsonb('auxiliary_waybill_sn_list')->nullable()->comment('辅助运单号，辅助仓库收包的单号');
            $table->jsonb('recipient_address')->comment('收件人(退货仓)地址');
            $table->jsonb('return_goods_list')->comment('退货商品列表');
            $table->jsonb('package_info')->nullable()->comment('包裹信息');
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
        // 创建索引
        Schema::table('temu_query_return_orders', function (Blueprint $table) {
            $table->index('return_orderable_type', 'temu_query_return_orders_return_orderable_type_index');
            $table->index('return_orderable_id', 'temu_query_return_orders_return_orderable_id_index');
            $table->index('return_order_no', 'temu_query_return_orders_return_order_no_index');
            $table->index('waybill_sn', 'temu_query_return_orders_waybill_sn_index');
            $table->index('state', 'temu_query_return_orders_state_index');
            $table->index('user_id', 'temu_query_return_orders_user_id_index');
            $table->index('cw_warehouse_code', 'temu_query_return_orders_cw_warehouse_code_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_return_orders');
    }
}
