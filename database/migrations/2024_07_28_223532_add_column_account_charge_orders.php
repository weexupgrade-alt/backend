<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnAccountChargeOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->string('sub_payment_name')->nullable()->comment('支付平台对应支付子产品名称');
            $table->decimal("req_payment_amount")->nullable()->comment('提交给支付平台的充值金额，方便对账');
            $table->index('created_at');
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
            $table->dropColumn('sub_payment_name');
            $table->dropColumn('req_payment_amount');
            $table->dropIndex('created_at');
        });
    }
}
