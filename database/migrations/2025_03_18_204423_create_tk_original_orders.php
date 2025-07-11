<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTkOriginalOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tk_original_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tk_pull_order_log_id')->nullable()->comment('TK拉取订单日志 ID (额外字段)');
            $table->unsignedBigInteger('third_party_shop_info_id')->nullable()->comment('第三方店铺信息 ID (额外字段)');
            $table->string('tk_order_id')->nullable()->unique()->comment('TK订单 ID (转化字段)');
            $table->unsignedBigInteger('user_id')->nullable()->comment('至美通用户 ID (额外字段)');
            $table->string('tk_warehouse_id')->nullable()->comment('TK仓库 ID (额外字段)');
            $table->string('warehouse_code')->nullable()->comment('货主仓库编码');
            $table->string('fulfillment_type')->nullable()->comment('履约类型: FULFILLMENT_BY_SELLER|FULFILLMENT_BY_TIKTOK|FULFILLMENT_BY_DILAYANI_TOKOPEDIA');
            $table->string('shipping_type')->nullable()->comment('运输类型: TIKTOK 卖家从抖音获取运单标签|SELLER 卖家自行发货');
            $table->string('split_or_combine_tag')->nullable()->comment('指示订单是拆分还是合并: COMBINED|SPLIT');
            $table->string('status')->nullable()->comment('订单状态: UNPAID|ON_HOLD|AWAITING_SHIPMENT|PARTIALLY_SHIPPING|AWAITING_COLLECTION|IN_TRANSIT|DELIVERED|COMPLETED|CANCELLED');
            $table->string('state')->nullable()->comment('订单处理状态 (额外字段)');
            $table->text('abnormal_reason')->nullable()->comment('异常原因');
            $table->unsignedBigInteger('abnormal_code')->nullable()->comment('异常code (额外字段)');
            $table->jsonb('recipient_address')->nullable()->comment('收货地址详情对象');
            $table->jsonb('packages')->nullable()->comment('packages 数组');
            $table->jsonb('line_items')->nullable()->comment('订单条目详情数组');
            $table->string('shipping_provider_id')->nullable()->comment('当前货运提供商的 ID');
            $table->string('shipping_provider')->nullable()->comment('当前货运提供商名称');
            $table->integer('create_time')->nullable()->comment('订单创建时间');
            $table->integer('update_time')->nullable()->comment('订单更新时间');
            $table->string('buyer_user_id')->nullable()->comment('买家用户 ID (转化字段)');
            $table->string('tracking_number')->nullable()->comment('货运单号 (包裹发货后可用)');
            $table->text('buyer_message')->nullable()->comment('买家备注');
            $table->string('buyer_email')->nullable()->comment('买家邮箱');
            $table->integer('request_cancel_time')->nullable()->comment('卖家请求取消订单的时间');
            $table->string('cancellation_initiator')->nullable()->comment('取消订单的发起者: SELLER|BUYER|SYSTEM');
            $table->integer('cancel_order_sla_time')->nullable()->comment('平台指定的订单自动取消时间');
            $table->text('cancel_reason')->nullable()->comment('取消原因');
            $table->integer('cancel_time')->nullable()->comment('订单更新为已取消的时间');
            $table->integer('collection_due_time')->nullable()->comment('若订单状态未更新为 IN_TRANSIT，则超过此时间订单自动取消');
            $table->integer('collection_time')->nullable()->comment('订单状态更改为 IN_TRANSIT 的时间');
            $table->string('delivery_option_id')->nullable()->comment('配送选项 ID (映射卖家配置的物流发货模板)');
            $table->string('delivery_option_name')->nullable()->comment('配送选项名称: Economy Shipping|Standard Shipping|Express Shipping');
            $table->integer('delivery_option_required_delivery_time')->nullable()->comment('订单应在此时间之前送达');
            $table->integer('delivery_sla_time')->nullable()->comment('平台指定的最迟交付时间');
            $table->integer('delivery_time')->nullable()->comment('订单状态更改为 DELIVERED 的时间');
            $table->string('delivery_type')->nullable()->comment('配送类型: HOME_DELIVERY|COLLECTION_POINT');
            $table->integer('delivery_due_time')->nullable()->comment('交付截止时间 (未交付订单将被取消)');
            $table->string('auto_combine_group_id')->nullable()->comment('直播期间为同一客户订单分配的标识符 (用于订单组合)');
            $table->jsonb('handling_duration')->nullable()->comment('订单处理时长详情 (对象格式)');
            $table->boolean('has_updated_recipient_address')->nullable()->comment('收件人地址是否已更新');
            $table->boolean('is_buyer_request_cancel')->nullable()->comment('买家是否有取消请求待处理');
            $table->boolean('is_cod')->nullable()->comment('是否货到付款');
            $table->boolean('is_on_hold_order')->nullable()->comment('是否已更改为 ON_HOLD 状态');
            $table->boolean('is_replacement_order')->nullable()->comment('是否替换订单');
            $table->string('replaced_order_id')->nullable()->comment('被替换订单的 ID');
            $table->boolean('is_sample_order')->nullable()->comment('是否样品订单');
            $table->string('order_type')->nullable()->comment('订单类型: ZERO_LOTTERY|PRE_ORDER|MADE_TO_ORDER|BACK_ORDER');
            $table->integer('paid_time')->nullable()->comment('订单支付时间');
            $table->jsonb('payment')->nullable()->comment('支付信息详情');
            $table->string('payment_method_name')->nullable()->comment('支付方式名称');
            $table->integer('pick_up_cut_off_time')->nullable()->comment('东南亚地区: 为避免 LDR，包裹需在此时间之前被取走');
            $table->integer('release_date')->nullable()->comment('订单处理开始时间 (变更为 AWAITING_SHIPMENT 的时间)');
            $table->integer('rts_sla_time')->nullable()->comment('平台指定的最迟发货时间');
            $table->integer('rts_time')->nullable()->comment('卖家发货调用 Ship Package API 成功的时间');
            $table->text('seller_note')->nullable()->comment('卖家中心备注');
            $table->integer('shipping_due_time')->nullable()->comment('若订单状态未更新为 AWAITING_COLLECTION，则超过此时间订单自动取消');
            $table->integer('tts_sla_time')->nullable()->comment('平台指定的最迟取货时间');
            $table->string('commerce_platform')->nullable()->comment('印度尼西亚: 订单放置平台');
            $table->string('cpf')->nullable()->comment('巴西: 发票号码');
            $table->string('cpf_name')->nullable()->comment('巴西: 发票号码对应的名称');
            $table->string('need_upload_invoice')->nullable()->comment('巴西市场: 是否需要上传发票 (UNKNOWN|NEED_INVOICE|NO_NEED|INVOICE_UPLOADED)');
            $table->integer('fast_dispatch_sla_time')->nullable()->comment('泰国/菲律宾: 为获得 NDD 次日送达激励的最晚收集时间');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'tk_order_id']);
        });
        // 添加索引
        Schema::table('tk_original_orders', function (Blueprint $table) {
            $table->index('user_id', 'tk_original_orders_user_id_index');
            $table->index('tk_order_id', 'tk_original_orders_tk_order_id_index');
            $table->index('tk_pull_order_log_id', 'tk_original_orders_tk_pull_order_log_id_index');
            $table->index('third_party_shop_info_id', 'tk_original_orders_third_party_shop_info_id_index');
            $table->index('tk_warehouse_id', 'tk_original_orders_tk_warehouse_id_index');
            $table->index('warehouse_code', 'tk_original_orders_warehouse_code_index');
            $table->index('state', 'tk_original_orders_state_index');
            $table->index('status', 'tk_original_orders_status_index');
            $table->index('created_at', 'tk_original_orders_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tk_original_orders');
    }
}
