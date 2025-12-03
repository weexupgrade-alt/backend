<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSfCustomerLabelOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sf_customer_label_orders', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键');
            $table->unsignedBigInteger('outbound_order_id')->nullable()->comment('至美通出库单ID');
            $table->unsignedBigInteger('sf_user_id')->comment('关联 sf_users 表的 id 字段');
            $table->unsignedBigInteger('user_id')->comment('关联 user 表的 id 字段');
            $table->string('state', 255)->comment('顺丰出库单状态');
            $table->string('delete_reason', 255)->nullable()->comment('删除原因');
            $table->text('abnormal_reason')->nullable()->comment('异常原因');
            $table->string('transaction_id', 255)->comment('事务ID，去重用');
            $table->string('company_code', 255)->comment('货主编码(由顺丰提供)');
            $table->string('warehouse_code', 255)->comment('仓库编码(由顺丰提供)');
            $table->string('sf_order_type', 255)->default('10')->comment('SF订单类型 10销售订单 20返厂订单 30换货订单 40调拨订单 50退仓订单 90NPR订单 949出库到店');
            $table->string('erp_order', 255)->comment('订单号');
            $table->string('shipment_id', 255)->comment('出库单号');
            $table->string('order_note', 512)->nullable()->comment('订单备注');
            $table->string('package_note', 255)->nullable()->comment('包装备注');
            $table->timestamp('trade_order_date_time')->nullable()->comment('下单时间 格式：YYYY-MM-DD HH24:MI:SS');
            $table->timestamp('pay_date_time')->nullable()->comment('付款时间 格式：YYYY-MM-DD HH24:MI:SS');
            $table->string('company_note', 512)->nullable()->comment('商家备注');
            $table->string('shop_name', 255)->nullable()->comment('店铺名称');
            $table->string('trade_platform', 255)->nullable()->comment('交易平台');
            $table->string('trade_order', 255)->nullable()->comment('平台交易号，比如淘宝交易号等等');
            $table->string('complete_delivery', 255)->nullable()->default('Y')->comment('是否需要整单发货 Y 是  N 否');
            $table->string('delivery_requested', 255)->nullable()->comment('配送要求');
            $table->string('payment_method', 255)->nullable()->comment('客户支付方式');
            $table->decimal('freight', 19, 5)->nullable()->comment('订单支付运费');
            $table->decimal('order_total_amount', 19, 5)->nullable()->comment('订单总金额');
            $table->decimal('order_discount', 19, 5)->nullable()->comment('订单优惠金额');
            $table->decimal('actual_amount', 19, 5)->nullable()->comment('实际支付金额');
            $table->string('scheduled_ship_date', 255)->nullable()->comment('预计发货时间（允许空字符串）');
            $table->string('is_invoice', 255)->nullable()->comment('是否需要发票：Y-是，N-否');
            $table->string('invoice_content', 255)->nullable()->comment('发票内容');
            $table->integer('priority')->nullable()->default(1)->comment('订单优先级，3正常，2加急，1特急');
            $table->string('receiver_to', 255)->nullable()->comment('收方客户编码');
            $table->string('receiver_company', 255)->default('个人')->comment('收件方公司');
            $table->string('receiver_name', 255)->comment('收件方姓名');
            $table->string('receiver_email', 255)->nullable()->comment('收件方电子邮箱');
            $table->string('receiver_zip_code', 255)->comment('收件方邮编');
            $table->string('receiver_mobile', 255)->nullable()->comment('收件方手机(手机和电话必选一个)');
            $table->string('receiver_phone', 255)->nullable()->comment('收件方电话(手机和电话必选一个)');
            $table->string('receiver_country', 255)->default('中国')->comment('收件方国家');
            $table->string('receiver_province', 255)->nullable()->comment('收件方省份');
            $table->string('receiver_city', 255)->nullable()->comment('收件方城市');
            $table->string('receiver_city_code', 255)->nullable()->comment('目的地城市代码');
            $table->string('receiver_area', 255)->nullable()->comment('收件方区/县');
            $table->string('receiver_address', 512)->comment('收件方地址');
            $table->string('sender_company', 255)->nullable()->default('个人')->comment('寄件方公司');
            $table->string('sender_name', 255)->nullable()->comment('寄件方姓名');
            $table->string('sender_email', 255)->nullable()->comment('寄件方电子邮箱');
            $table->string('sender_zip_code', 255)->nullable()->comment('寄件方邮编');
            $table->string('sender_mobile', 255)->nullable()->comment('寄件方手机(手机和电话必选一个)');
            $table->string('sender_phone', 255)->nullable()->comment('寄件方电话(手机和电话必选一个)');
            $table->string('sender_country', 255)->nullable()->default('中国')->comment('寄件方国家');
            $table->string('sender_province', 255)->nullable()->comment('寄件方省份');
            $table->string('sender_city', 255)->nullable()->comment('寄件方城市');
            $table->string('sender_city_code', 255)->nullable()->comment('寄件方城市代码');
            $table->string('sender_area', 255)->nullable()->comment('寄件方区/县');
            $table->string('sender_address', 512)->nullable()->comment('寄件方地址');
            $table->string('dept_code', 255)->nullable()->comment('原寄地代码分点部代码');
            $table->string('carrier', 255)->nullable()->comment('承运商（请参考附录4.2：承运商和承运商产品表）');
            $table->string('carrier_product', 255)->nullable()->comment('承运商产品（请参考附录4.2：承运商和承运商产品表）');
            $table->string('waybill_no', 255)->nullable()->comment('运单号');
            $table->string('route_numbers', 255)->nullable()->comment('线路编号');
            $table->string('payment_of_charge', 255)->nullable()->comment('运费支付方式(顺丰承运，则传1：寄付；3：第三方付)');
            $table->string('monthly_account', 255)->nullable()->comment('月结账号');
            $table->string('payment_district', 255)->nullable()->comment('付款地区(顺丰3：第三方付是要传入付款城市)');
            $table->string('return_service', 255)->nullable()->default('N')->comment('是否需要签回单 Y 是 N 否');
            $table->string('return_tracking', 255)->nullable()->comment('签回单号');
            $table->string('msg_security_code', 255)->nullable()->comment('短信验证码');
            $table->string('carrier_attr1', 255)->nullable()->comment('承运商属性1');
            $table->string('carrier_attr2', 255)->nullable()->comment('承运商属性2');
            $table->string('carrier_attr3', 255)->nullable()->comment('承运商属性3');
            $table->string('delivery_date', 255)->nullable()->comment('出库节点时间（允许空字符串）');
            $table->string('ident_zno', 255)->nullable()->comment('派件网点');
            $table->string('marker_value', 255)->nullable()->comment('EMS 格口号/大头笔值');
            $table->string('customs_type', 255)->nullable()->comment('报关类型');
            $table->string('customs_batch', 255)->nullable()->comment('报关批次');
            $table->string('customs_no', 255)->nullable()->comment('报关号');
            $table->string('tax_payment_of_charge', 255)->nullable()->comment('税金结算方式(只有 寄付、到付)');
            $table->string('tax_account', 255)->nullable()->comment('税金结算账号');
            $table->string('user_stamp', 255)->nullable()->comment('订单下发操作人');
            $table->string('waybill_no_print_label_url', 1024)->nullable()->comment('面单打印url');
            $table->string('waybill_no_print_invoice_url', 1024)->nullable()->comment('发票打印url');
            $table->string('waybill_no_print_size', 512)->nullable()->comment('面单尺寸');
            $table->string('intl_waybill_no', 512)->nullable()->comment('国际运单号');
            $table->string('erp_order_type', 512)->nullable()->comment('ERP订单类型');
            $table->string('shop_id', 255)->nullable()->comment('店铺ID');
            $table->string('required_delivery_date', 255)->nullable()->comment('要求发货时间');
            $table->string('waybill_no_print_label_url_intl', 1024)->nullable()->comment('国际件电子面单');
            $table->string('buyer_company', 255)->nullable()->comment('收件方公司');
            $table->string('buyer_name', 255)->nullable()->comment('收件方名称');
            $table->string('buyer_card_type', 255)->nullable()->comment('买方证件类型');
            $table->string('buyer_card_no', 255)->nullable()->comment('买方证件号');
            $table->string('buyer_account_no', 255)->nullable()->comment('买方账号');
            $table->string('buyer_email', 255)->nullable()->comment('买方电子邮件');
            $table->string('buyer_zip_code', 255)->nullable()->comment('买方邮编');
            $table->string('buyer_mobile', 255)->nullable()->comment('买方手机号');
            $table->string('buyer_phone', 255)->nullable()->comment('买方电话');
            $table->string('buyer_country', 255)->nullable()->comment('买方国家');
            $table->string('buyer_province', 255)->nullable()->comment('买方省份');
            $table->string('buyer_city', 255)->nullable()->comment('买方城市');
            $table->string('buyer_area', 255)->nullable()->comment('买方区县');
            $table->string('buyer_address', 512)->nullable()->comment('买方详细地址');
            $table->jsonb('order_added_services')->nullable()->comment('订单增值服务');
            $table->jsonb('carrier_added_services')->nullable()->comment('承运商增值服务');
            $table->jsonb('order_invoice')->nullable()->comment('发票信息');
            $table->jsonb('order_fees')->nullable()->comment('费用明细');
            $table->jsonb('order_parcel_customers')->nullable()->comment('客户箱号明细');
            $table->jsonb('order_shop_infos')->nullable()->comment('店铺商品明细');
            $table->jsonb('order_details')->nullable()->comment('订单商品明细');
            $table->jsonb('user_defs')->nullable()->comment('扩展字段');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('sf_customer_label_orders', function (Blueprint $table) {
            // 索引
            $table->index('transaction_id', 'idx_sf_customer_label_orders_transaction_id');
            $table->index('company_code', 'idx_sf_customer_label_orders_company_code');
            $table->index('erp_order', 'idx_sf_customer_label_orders_erp_order');
            $table->index('warehouse_code', 'idx_sf_customer_label_orders_warehouse_code');
            $table->index('shipment_id', 'idx_sf_customer_label_orders_shipment_id');
            $table->index('sf_user_id', 'idx_sf_customer_label_orders_sf_user_id');
            $table->index('user_id', 'idx_sf_customer_label_orders_user_id');
            $table->index('outbound_order_id', 'idx_sf_customer_label_orders_outbound_order_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('sf_customer_label_orders');
    }
}
