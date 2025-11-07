<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNewFieldsToChargeOrderTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            $table->string('creator_type')->nullable()->comment('创建者类型');
            $table->unsignedBigInteger('creator_id')->nullable()->comment('创建者ID');
            $table->decimal('remittance_amount_credited', 9, 2)->default(0)->comment("汇款实到金额");
            $table->boolean('user_visible')->default(true)->comment('用户可见');
            $table->index('creator_id');

            DB::statement("ALTER TABLE charge_orders DROP CONSTRAINT account_charge_orders_pay_state_check");
            // 增加了 draft 状态
            DB::statement("ALTER TABLE charge_orders ADD CONSTRAINT account_charge_orders_pay_state_check CHECK (pay_state IN ('unpaid','paid', 'paid_failed', 'pending', 'rejected','issued','draft'))");

            // 1. 先更新历史数据（将 user_id 迁移到 creator）
            
        });

        // 更新历史数据
        DB::table('charge_orders')
            ->whereNull('creator_id')
            ->whereNull('creator_type')
            ->whereNotNull('user_id')
            ->update([
                'creator_id' => DB::raw('user_id'),
                'creator_type' => 'App\User',
                'user_visible' => true,
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            $table->dropIndex(['creator_id']);

            $table->dropColumn([
                'creator_id',
                'remittance_amount_credited',
                'user_visible',
                'creator_type'
            ]);

            // DB::statement("ALTER TABLE charge_orders DROP CONSTRAINT account_charge_orders_pay_state_check");
            // DB::statement("ALTER TABLE charge_orders ADD CONSTRAINT account_charge_orders_pay_state_check CHECK (pay_state IN ('unpaid','paid', 'paid_failed', 'pending', 'rejected','issued'))");
        });
    }
}
