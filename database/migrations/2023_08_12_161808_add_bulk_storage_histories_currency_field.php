<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBulkStorageHistoriesCurrencyField extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_histories', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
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
            $table->dropColumn('currency');
        });
    }
}
