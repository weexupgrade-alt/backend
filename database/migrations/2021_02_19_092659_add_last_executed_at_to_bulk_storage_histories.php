<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLastExecutedAtToBulkStorageHistories extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->dateTime('last_executed_at')->nullable();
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
            $table->dropColumn('last_executed_at');
        });
    }
}
