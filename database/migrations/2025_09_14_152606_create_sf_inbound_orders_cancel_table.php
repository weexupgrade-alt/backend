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
        Schema::create('sf_inbound_orders_cancel', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id');
            $table->bigInteger('sf_user_id')->nullable();
            // 关联原入库单信息
            $table->string('sf_inbound_order_id', 255);
            // 接口必选字段
            $table->string('company_code', 255);
            $table->string('warehouse_code', 255);
            $table->string('order_code', 255);
            $table->string('erp_order', 255);
            $table->timestamp('created_at', 0)->nullable();
            $table->timestamp('updated_at', 0)->nullable();
            $table->softDeletes('deleted_at', 0);

            // 索引
            $table->index('user_id', 'idx_sf_cancel_user_id');
            $table->index('sf_user_id', 'idx_sf_cancel_sf_user_id');
            $table->index('sf_inbound_order_id', 'idx_sf_inbound_order_id');
            $table->index('company_code', 'idx_sf_cancel_company_code');
            $table->index('warehouse_code', 'idx_sf_cancel_warehouse_code');
            $table->index('order_code', 'idx_sf_cancel_order_code');
            $table->index('erp_order', 'idx_sf_cancel_erp_order');
            $table->unique(['company_code', 'erp_order'], 'uniq_sf_cancel_order');
        });

        // 注释
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.id IS '主键';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.user_id IS '所属至美通用户ID';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.sf_inbound_order_id IS '至美通关联入库单';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.sf_user_id IS '关联 sf_users 表的 id 字段';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.transaction_id IS '事务ID，去重用';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.company_code IS '货主编码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.warehouse_code IS '仓库编码';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.order_code IS '入库单号';");
        DB::statement("COMMENT ON COLUMN sf_inbound_orders_cancel.erp_order IS '订单号';");
    }

    public function down(): void
    {
        Schema::dropIfExists('sf_inbound_orders_cancel');
    }
};
