<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBankAccountsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('channel_name', 50)->comment('Channel name');
            $table->text('account_info')->comment('Account information JSON');
            $table->json('supported_currencies')->comment('Supported currencies');
            $table->boolean('is_active')->default(true)->comment('Is active');
            $table->timestamps();

            $table->index('channel_name');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bank_accounts');
    }
}
