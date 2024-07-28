<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterAccountChargeOrdersPayStateCheck extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //先删除约束，新增个3个值的约束（unpaid|paid|paid_failed）
        DB::statement("alter table account_charge_orders drop constraint if EXISTS account_charge_orders_pay_state_check;");
        DB::statement("alter table account_charge_orders add constraint account_charge_orders_pay_state_check
                check ((pay_state)::text = ANY (ARRAY [('unpaid'::character varying)::text, ('paid'::character varying)::text, ('paid_failed'::character varying)::text]));");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //先删除约束，新增个2个值的约束（unpaid|paid）
        DB::statement("alter table account_charge_orders drop constraint if EXISTS account_charge_orders_pay_state_check;");
        DB::statement("alter table account_charge_orders add constraint account_charge_orders_pay_state_check
                check ((pay_state)::text = ANY (ARRAY [('unpaid'::character varying)::text, ('paid'::character varying)::text]));");
    }
}
