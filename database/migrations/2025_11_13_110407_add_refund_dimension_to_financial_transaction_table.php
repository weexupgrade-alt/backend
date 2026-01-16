<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRefundDimensionToFinancialTransactionTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->string('refund_dimension')->nullable()->comment("返款维度");
            $table->unsignedBigInteger('refund_warehouse_id')->nullable()->comment("返款仓库");
            $table->string('refund_inbound_orders')->nullable()->comment("返款头程入库单");
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropColumn(['refund_dimension', 'refund_warehouse_id', 'refund_inbound_orders']);
        });
    }
}
