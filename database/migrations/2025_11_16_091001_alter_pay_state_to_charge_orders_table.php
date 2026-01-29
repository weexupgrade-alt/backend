<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterPayStateToChargeOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 更新历史数据
        DB::table('charge_orders')
            ->where('pay_state', 'issued')
            ->update([
                'pay_state' => 'paid'
            ]);
        Schema::table('charge_orders', function (Blueprint $table) {
            DB::statement("ALTER TABLE charge_orders DROP CONSTRAINT account_charge_orders_pay_state_check");
            // 增加了 draft 状态
            DB::statement("ALTER TABLE charge_orders ADD CONSTRAINT account_charge_orders_pay_state_check CHECK (pay_state IN ('unpaid','paid', 'paid_failed', 'pending', 'rejected','draft'))");
        });

        
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            //
        });
    }
}
