<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MergePickFailedColumnsInOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            // 添加新列
            $table->timestamp('pick_failed_at')->nullable()->after('hybrid_pick_failed_at')->index()->comment('拣货失败时间');
        });

        // 更新历史数据
        DB::statement("
            UPDATE outbound_orders
            SET pick_failed_at = robot_pick_failed_at
            WHERE robot_pick_failed_at IS NOT NULL
        ");

        DB::statement("
            UPDATE outbound_orders
            SET pick_failed_at = hybrid_pick_failed_at
            WHERE hybrid_pick_failed_at IS NOT NULL
        ");

        Schema::table('outbound_orders', function (Blueprint $table) {
            // 删除旧列
            $table->dropColumn(['robot_pick_failed_at', 'hybrid_pick_failed_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            // 恢复旧列
            $table->timestamp('robot_pick_failed_at')->nullable()->after('pick_failed_at');
            $table->timestamp('hybrid_pick_failed_at')->nullable()->after('robot_pick_failed_at');
        });

        // 恢复历史数据
        // 注意：回滚时无法准确恢复原始的两个字段值
        DB::statement("
            UPDATE outbound_orders
            SET robot_pick_failed_at = pick_failed_at,
                hybrid_pick_failed_at = pick_failed_at
        ");

        Schema::table('outbound_orders', function (Blueprint $table) {
            // 删除新列
            $table->dropColumn('pick_failed_at');
        });
    }
}
