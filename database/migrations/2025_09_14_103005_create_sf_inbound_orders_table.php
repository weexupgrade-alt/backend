<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSfInboundOrdersTable extends Migration
{
    public function up(): void
    {
        Schema::create('sf_inbound_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('sf_user_id')->comment('关联 sf_users 表的 id 字段');
            $table->bigInteger('user_id')->comment('所属至美通用户ID');
            $table->bigInteger('inbound_order_id')->nullable()->comment('关联 至美通入库单ID');
            $table->string('state', 225)->default('draft')->comment('状态 draft-草稿, submitted-已提交, processed-已处理, cancelled-已取消');
            $table->string('transaction_id', 225)->comment('事务ID，去重用');
            $table->string('company_code', 225)->comment('货主编码');
            $table->string('warehouse_code', 225)->comment('仓库编码');
            $table->timestamp('close_date')->nullable()->comment('关单时间');
            $table->string('delete_reason', 255)->nullable()->comment('删除原因');
            $table->text('abnormal_reason')->nullable()->comment('异常原因');
            $table->string('monthly_account', 225)->nullable()->comment('月结账号');
            $table->string('receipt_id', 225)->comment('入库单号');
            $table->string('erp_order', 225)->comment('订单号码');
            $table->string('erp_order_type', 225)->comment('客户订单类型');
            $table->string('sf_order_type', 225)->comment('顺丰订单类型(10/20/30/40/50/60)');
            $table->timestamp('order_date', 0)->nullable()->comment('订单日期(客户ERP生成时间)');
            $table->string('buyer', 225)->nullable()->comment('采购员');
            $table->string('buyer_phone', 256)->nullable()->comment('采购员联系方式');
            $table->timestamp('scheduled_receipt_date', 0)->comment('预计收货时间');
            $table->string('vendor_code', 225)->comment('供应商代码');
            $table->string('original_order_no', 225)->nullable()->comment('原销售订单号');
            $table->string('note', 225)->nullable()->comment('采购订单备注');
            $table->string('license_plate_number', 225)->nullable()->comment('车辆号');
            $table->string('driver', 225)->nullable()->comment('司机');
            $table->string('driver_calls', 225)->nullable()->comment('司机电话');
            $table->string('trade_platform', 225)->nullable()->comment('交易平台');
            $table->string('trade_order', 225)->nullable()->comment('平台交易号');
            $table->string('carrier_code', 225)->nullable()->comment('承运商编码');
            $table->decimal('total_weight', 19, 5)->nullable()->comment('总重量(g)');
            $table->decimal('total_volume', 19, 5)->nullable()->comment('总体积(cm3)');
            $table->decimal('tay_num', 19, 5)->nullable()->comment('预报总托数');
            $table->decimal('box_num', 19, 5)->nullable()->comment('预报总箱数');
            $table->string('transport_type', 225)->nullable()->comment('运输方式');
            $table->boolean('need_clearance_doc')->nullable()->comment('是否需要清关文件');
            $table->string('vat', 225)->nullable()->comment('税号');
            $table->string('international_type', 225)->nullable()->comment('国际系统来源');
            $table->string('user_def1', 512)->nullable()->comment('预留字段1');
            $table->string('user_def2', 512)->nullable()->comment('预留字段2');
            $table->string('user_def3', 512)->nullable()->comment('预留字段3');
            $table->string('user_def4', 512)->nullable()->comment('预留字段4');
            $table->string('user_def5', 512)->nullable()->comment('预留字段5');
            $table->string('user_def6', 512)->nullable()->comment('预留字段6');
            $table->string('user_def7', 512)->nullable()->comment('预留字段7');
            $table->string('user_def8', 512)->nullable()->comment('预留字段8');
            $table->string('user_def9', 512)->nullable()->comment('预留字段9');
            $table->string('user_def10', 512)->nullable()->comment('预留字段10');
            $table->string('user_def11', 512)->nullable()->comment('预留字段11');
            $table->string('user_def12', 512)->nullable()->comment('预留字段12');
            $table->string('user_def13', 512)->nullable()->comment('预留字段13');
            $table->string('user_def14', 512)->nullable()->comment('预留字段14');
            $table->string('user_def15', 512)->nullable()->comment('预留字段15');
            $table->string('user_def16', 512)->nullable()->comment('预留字段16');
            $table->string('user_def17', 512)->nullable()->comment('预留字段17');
            $table->string('user_def18', 512)->nullable()->comment('预留字段18');
            $table->string('user_def19', 512)->nullable()->comment('预留字段19');
            $table->string('user_def20', 512)->nullable()->comment('预留字段20');
            $table->jsonb('details')->nullable()->comment('Details 数据 jsonb 包含箱子数据、 SerialNumber 序列号数据');
            $table->jsonb('details_put_away')->nullable()->comment('Details 数据 记录已上架的数据');
            $table->timestamp('put_away_date')->nullable()->comment('首次上架时间');
            $table->jsonb('cabinets')->nullable()->comment('Cabinets 数据 jsonb 包含柜数据');
            $table->jsonb('vehicles')->nullable()->comment('Vehicles 数据 jsonb 包含车辆数据');
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('sf_inbound_orders', function (Blueprint $table) {
            $table->index('inbound_order_id', 'sf_inbound_orders_inbound_order_id_index');
            $table->index('state', 'sf_inbound_orders_state_index');
            $table->index('transaction_id', 'sf_inbound_orders_transaction_id_index');
            $table->index('receipt_id', 'sf_inbound_orders_receipt_id_index');
            $table->index('order_date', 'sf_inbound_orders_order_date_index');
            $table->index('vendor_code', 'sf_inbound_orders_vendor_code_index');
            $table->index('original_order_no', 'sf_inbound_orders_original_order_no_index');
            $table->index('trade_platform', 'sf_inbound_orders_trade_platform_index');
            $table->index('trade_order', 'sf_inbound_orders_trade_order_index');
            $table->index('carrier_code', 'sf_inbound_orders_carrier_code_index');
            $table->index('company_code', 'sf_inbound_orders_company_code_index');
            $table->index('erp_order', 'sf_inbound_orders_erp_order_index');
            $table->index('scheduled_receipt_date', 'sf_inbound_orders_scheduled_receipt_date_index');
            $table->index('sf_order_type', 'sf_inbound_orders_sf_order_type_index');
            $table->index('sf_user_id', 'sf_inbound_orders_sf_user_id_index');
            $table->index('user_id', 'sf_inbound_orders_user_id_index');
            $table->index('warehouse_code', 'sf_inbound_orders_warehouse_code_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_inbound_orders');
    }
}

