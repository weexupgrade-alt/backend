<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sf_inbound_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id');
            $table->bigInteger('sf_user_id');
            $table->string('inbound_order_id', 225)->nullable();// 关联的至美通入库单ID
            $table->string('state', 225)->default('draft');
            $table->string('transaction_id', 225);
            $table->string('company_code', 225);
            $table->string('warehouse_code', 225);
            $table->string('monthly_account', 225)->nullable();
            $table->string('receipt_id', 225);
            $table->string('erp_order', 225);
            $table->string('erp_order_type', 225);
            $table->string('sf_order_type', 225);
            $table->timestamp('order_date', 0)->nullable();
            $table->string('buyer', 225)->nullable();
            $table->string('buyer_phone', 256)->nullable();
            $table->timestamp('scheduled_receipt_date', 0);
            $table->string('vendor_code', 225);
            $table->string('original_order_no', 225)->nullable();
            $table->string('note', 225)->nullable();
            $table->string('license_plate_number', 225)->nullable();
            $table->string('driver', 225)->nullable();
            $table->string('driver_calls', 225)->nullable();
            $table->string('trade_platform', 225)->nullable();
            $table->string('trade_order', 225)->nullable();
            $table->string('carrier_code', 225)->nullable();
            $table->decimal('total_weight', 19, 5)->nullable();
            $table->decimal('total_volume', 19, 5)->nullable();
            $table->decimal('tay_num', 19, 5)->nullable();
            $table->decimal('box_num', 19, 5)->nullable();
            $table->string('transport_type', 225)->nullable();
            $table->boolean('need_clearance_doc')->nullable();
            $table->string('vat', 225)->nullable();
            $table->string('international_type', 225)->nullable();
            // 预留字段 1-20
            $table->string('user_def1', 512)->nullable();
            $table->string('user_def2', 512)->nullable();
            $table->string('user_def3', 512)->nullable();
            $table->string('user_def4', 512)->nullable();
            $table->string('user_def5', 512)->nullable();
            $table->string('user_def6', 512)->nullable();
            $table->string('user_def7', 512)->nullable();
            $table->string('user_def8', 512)->nullable();
            $table->string('user_def9', 512)->nullable();
            $table->string('user_def10', 512)->nullable();
            $table->string('user_def11', 512)->nullable();
            $table->string('user_def12', 512)->nullable();
            $table->string('user_def13', 512)->nullable();
            $table->string('user_def14', 512)->nullable();
            $table->string('user_def15', 512)->nullable();
            $table->string('user_def16', 512)->nullable();
            $table->string('user_def17', 512)->nullable();
            $table->string('user_def18', 512)->nullable();
            $table->string('user_def19', 512)->nullable();
            $table->string('user_def20', 512)->nullable();
            $table->string('delete_reason', 512)->nullable();
            // Details 数据 jsonb 包含 SerialNumber 序列号数据
            $table->jsonb('details')->nullable();
            // Cabinets 数据 jsonb 包含柜数据
            $table->jsonb('cabinets')->nullable();
            // Vehicles 数据 jsonb 包含车辆数据
            $table->jsonb('vehicles')->nullable();

            $table->timestamp('created_at', 0)->nullable();
            $table->timestamp('updated_at', 0)->nullable();
            $table->softDeletes('deleted_at', 0);

            // 索引
            $table->index('company_code', 'idx_sf_po_company_code');
            $table->index('warehouse_code', 'idx_sf_po_warehouse_code');
            $table->index('vendor_code', 'idx_sf_po_vendor_code');
            $table->index('scheduled_receipt_date', 'idx_sf_po_scheduled_date');
            $table->index('sf_order_type', 'idx_sf_po_sf_order_type');
            $table->index('erp_order', 'idx_sf_po_erp_order');
            $table->index('user_id', 'idx_sf_po_user_id');
            $table->index('sf_user_id', 'idx_sf_po_sf_user_id');
        });

        // 注释
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.id IS '主键';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_id IS '所属至美通用户ID';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.sf_user_id IS '关联 sf_users 表的 id 字段';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.inbound_order_id IS '关联 至美通入库单ID';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.transaction_id IS '事务ID，去重用';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.company_code IS '货主编码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.warehouse_code IS '仓库编码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.monthly_account IS '月结账号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.receipt_id IS '入库单号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.erp_order IS '订单号码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.erp_order_type IS '客户订单类型';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.sf_order_type IS '顺丰订单类型(10/20/30/40/50/60)';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.order_date IS '订单日期(客户ERP生成时间)';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.buyer IS '采购员';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.buyer_phone IS '采购员联系方式';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.scheduled_receipt_date IS '预计收货时间';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.vendor_code IS '供应商代码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.original_order_no IS '原销售订单号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.note IS '采购订单备注';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.license_plate_number IS '车辆号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.driver IS '司机';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.driver_calls IS '司机电话';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.trade_platform IS '交易平台';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.trade_order IS '平台交易号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.carrier_code IS '承运商编码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.total_weight IS '总重量(g)';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.total_volume IS '总体积(cm3)';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.tay_num IS '预报总托数';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.box_num IS '预报总箱数';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.transport_type IS '运输方式';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.need_clearance_doc IS '是否需要清关文件';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.vat IS '税号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.international_type IS '国际系统来源';");
        // details
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.details IS 'Details 数据 jsonb 包含箱子数据、 SerialNumber 序列号数据';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.cabinets IS 'Cabinets 数据 jsonb 包含柜数据';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.vehicles IS 'Vehicles 数据 jsonb 包含车辆数据';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def1 IS '预留字段1';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def2 IS '预留字段2';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def3 IS '预留字段3';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def4 IS '预留字段4';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def5 IS '预留字段5';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def6 IS '预留字段6';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def7 IS '预留字段7';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def8 IS '预留字段8';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def9 IS '预留字段9';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def10 IS '预留字段10';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def11 IS '预留字段11';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def12 IS '预留字段12';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def13 IS '预留字段13';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def14 IS '预留字段14';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def15 IS '预留字段15';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def16 IS '预留字段16';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def17 IS '预留字段17';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def18 IS '预留字段18';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def19 IS '预留字段19';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders.user_def20 IS '预留字段20';");
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_inbound_orders');
    }
};
