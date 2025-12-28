<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOfflineChargeFieldsToChargeOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('charge_orders', function (Blueprint $table) {
            $table->enum('charge_type', ['online', 'offline'])->default('online')->comment('Charge type');
            $table->date('remittance_date')->nullable()->comment('Remittance date');
            $table->string('remittance_channel', 50)->nullable()->comment('Remittance channel');
            $table->string('remittance_currency', 10)->nullable()->comment('Remittance currency');
            $table->string('payer_name')->nullable()->comment('Payer name or company');
            $table->text('payment_voucher')->nullable()->comment('Payment voucher');
            $table->string('bank_transaction_no', 100)->nullable()->comment('Bank transaction number');
            $table->bigInteger('reviewer_id')->nullable()->comment('Reviewer ID');
            $table->timestamp('review_time')->nullable()->comment('Review time');
            $table->text('review_comment')->nullable()->comment('Review comment');
            $table->text('review_image')->nullable()->comment('Review image');
            $table->string('statement_id', 100)->nullable()->comment('Statement ID');

            $table->index(['charge_type']);
            $table->index(['user_id', 'charge_type']);
            $table->index('remittance_date');
            $table->index('statement_id');

            DB::statement("ALTER TABLE charge_orders DROP CONSTRAINT account_charge_orders_pay_state_check");
            DB::statement("ALTER TABLE charge_orders ADD CONSTRAINT account_charge_orders_pay_state_check CHECK (pay_state IN ('unpaid','paid', 'paid_failed', 'pending', 'rejected','issued'))");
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
            $table->dropIndex(['charge_type']);
            $table->dropIndex(['user_id', 'charge_type']);
            $table->dropIndex(['remittance_date']);
            $table->dropIndex(['statement_id']);

            $table->dropColumn([
                'charge_type',
                'remittance_date',
                'remittance_channel',
                'remittance_currency',
                'payer_name',
                'payment_voucher',
                'bank_transaction_no',
                'reviewer_id',
                'review_time',
                'review_comment',
                'review_image',
                'statement_id'
            ]);

            DB::statement("ALTER TABLE charge_orders DROP CONSTRAINT account_charge_orders_pay_state_check");
            DB::statement("ALTER TABLE charge_orders ADD CONSTRAINT account_charge_orders_pay_state_check CHECK (pay_state IN ('unpaid','paid', 'paid_failed'))");
        });
    }
}
