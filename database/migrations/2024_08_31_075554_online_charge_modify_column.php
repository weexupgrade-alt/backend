<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OnlineChargeModifyColumn extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->decimal('service_fee_rate', 5, 2)->default(0)->comment("服务费费率");
            $table->decimal('service_fee_amount', 9, 2)->default(0)->comment("服务费金额");
            $table->decimal('actual_deposit_amount', 9, 2)->default(0)->comment("服务费金额");
            $table->decimal('current_exchange_rate', 9, 4)->default(0)->comment("入账金额到支付金额转换汇率");
            $table->string('payment_amount_currency')->nullable()->comment("充值支付金额提交给支付平台对应币种（汇聚为人民币）");
            $table->dropColumn('exchange_rate');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->dropColumn('service_fee_rate');
            $table->dropColumn('service_fee_amount');
            $table->dropColumn('actual_deposit_amount');
            $table->dropColumn('current_exchange_rate');
            $table->dropColumn('payment_amount_currency');
            $table->string('exchange_rate')->nullable();
        });
    }
}
