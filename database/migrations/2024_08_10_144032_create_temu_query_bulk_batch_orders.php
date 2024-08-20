<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryBulkBatchOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_bulk_batch_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->string('cw_custom_code')->comment('认证仓的货主 code');
            $table->string('state')->comment('发货单跟进状态');
            $table->string('cw_provider_code')->comment('服务商code');
            $table->string('cw_provider_name')->comment('服务商名称');
            $table->string('platform')->comment('平台，默认 Temu');
            $table->string('cw_warehouse_code')->nullable()->comment('合作仓仓库的代码');
            $table->string('cw_warehouse_name')->nullable()->comment('合作仓仓库的名称');
            $table->string('cw_warehouse_region_code')->nullable()->comment('合作仓的实际仓库区域二字码');
            $table->string('logistics_product_list')->nullable()->comment('可以用的物流产品列表');
            $table->string('batch_order_no')->comment('temu的批次订单号，可作为幂等健');
            $table->integer('estimated_delivery_time')->nullable()->comment('预计送达时间');
            $table->integer('estimated_shipping_time')->nullable()->comment('预计发货时间');
            $table->jsonb('order_list')->comment('订单列表信息');
            $table->integer('create_order_ts')->nullable()->comment('创建订单时间，秒级时间戳');
            $table->string('carrier_name')->comment('物流商品牌');
            $table->string('tracking_number')->comment('运单号');
            $table->text('shipping_label')->comment('尾程面单图片');
            $table->string('img_type')->comment('尾程面单图片类型');
            $table->integer('img_rotate_degree')->nullable()->comment('面单旋转度数 正表示顺时针旋转，负表示逆时针旋转');
            $table->string('carrier_service')->nullable()->comment('物流服务');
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

        // 添加索引
        Schema::table('temu_query_bulk_batch_orders', function (Blueprint $table) {
            $table->index('batch_order_no', 'temu_query_bulk_batch_orders_batch_order_no_index');
            $table->index('user_id', 'temu_query_bulk_batch_orders_user_id_index');
            $table->index('state', 'temu_query_bulk_batch_orders_state_index');
            $table->index('tracking_number', 'temu_query_bulk_batch_orders_tracking_number_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_bulk_batch_orders');
    }
}
