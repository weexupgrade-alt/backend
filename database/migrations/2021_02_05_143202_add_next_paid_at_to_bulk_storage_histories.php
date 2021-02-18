<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNextPaidAtToBulkStorageHistories extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->dateTime('last_paid_at')->nullable();
            $table->dateTime('next_paid_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->dropColumn('last_paid_at');
            $table->dropColumn('next_paid_at');
        });
    }
}
