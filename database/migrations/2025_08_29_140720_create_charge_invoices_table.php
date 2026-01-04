<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateChargeInvoicesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('charge_invoices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('charge_order_id')->comment('Charge order ID');
            $table->bigInteger('user_id')->comment('User ID');
            $table->enum('invoice_type', ['vat', 'invoice'])->comment('Invoice type');
            $table->string('company_name')->comment('Company name');
            $table->string('tax_number', 100)->nullable()->comment('Tax number');
            $table->string('registration_number', 100)->nullable()->comment('Registration/Tax registration number');
            $table->text('company_address')->nullable()->comment('Company address');
            $table->string('email')->nullable()->comment('Email address');
            $table->enum('invoice_status', ['pending', 'issued', 'rejected'])->default('pending')->comment('Invoice status');
            $table->text('invoice_file')->nullable()->comment('Invoice file path');
            $table->bigInteger('reviewer_id')->nullable()->comment('Reviewer ID');
            $table->timestamp('review_time')->nullable()->comment('Review time');
            $table->text('review_comment')->nullable()->comment('Review comment');
            $table->text('review_image')->nullable()->comment('Review image');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['charge_order_id']);
            $table->index(['user_id', 'invoice_status']);
            $table->index(['invoice_type', 'invoice_status']);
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
        Schema::dropIfExists('charge_invoices');
    }
}
