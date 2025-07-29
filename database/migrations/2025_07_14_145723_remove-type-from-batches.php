<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * 删除多个表中的多态类型字段
     * - outbound_order_picking_batches 表的 batchable_type 字段
     * - hybrid_picking_order_job_tasks 表的 orderable_type 字段
     * - robot_order_job_tasks 表的 orderable_type 字段
     *
     * @return void
     */
    public function up(): void
    {
        // 删除 outbound_order_picking_batches 表的 batchable_type 字段
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->dropColumn('batchable_type');
        });

        // 删除 hybrid_picking_order_job_tasks 表的 orderable_type 字段
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            $table->dropColumn('orderable_type');
        });

        // 删除 robot_order_job_tasks 表的 orderable_type 字段
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            $table->dropColumn('orderable_type');
        });
    }

    /**
     * 还原删除操作，重新添加被删除的多态类型字段
     *
     * @return void
     */
    public function down(): void
    {
        // 还原 outbound_order_picking_batches 表的 batchable_type 字段
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->string('batchable_type')->nullable()->comment('批次类型');
        });

        // 还原 hybrid_picking_order_job_tasks 表的 orderable_type 字段
        Schema::table('hybrid_picking_order_job_tasks', function (Blueprint $table) {
            $table->string('orderable_type')->nullable()->comment('订单类型');
        });

        // 还原 robot_order_job_tasks 表的 orderable_type 字段
        Schema::table('robot_order_job_tasks', function (Blueprint $table) {
            $table->string('orderable_type')->nullable()->comment('订单类型');
        });
    }
};
