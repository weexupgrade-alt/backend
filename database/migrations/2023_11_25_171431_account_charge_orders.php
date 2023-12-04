<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->string('charge_order_id', 255)->nullable()->comment('系统生成唯一充值标识ID');
            $table->timestamp('charge_at')->nullable()->comment('发起充值时间');
            $table->unique(['payment', 'payment_id']);
        });
        \Illuminate\Support\Facades\DB::table('account_charge_orders')->update([
            'charge_order_id' => DB::raw('payment_id'),
        ]);
        Schema::table('account_charge_orders', function (Blueprint $table) {
            $table->unique('charge_order_id');
            $table->string('charge_order_id', 255)->nullable(false)->comment('系统生成唯一充值标识ID')->change();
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
            $table->dropUnique('account_charge_orders_charge_order_id_unique');
            $table->dropUnique('account_charge_orders_payment_payment_id_unique');
            $table->dropColumn('charge_order_id');
            $table->dropColumn('charge_at');
        });
    }
};
