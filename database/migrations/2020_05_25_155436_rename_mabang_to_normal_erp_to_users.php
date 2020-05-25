<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class RenameMabangToNormalErpToUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('erp_name')->nullable();
            $table->renameColumn('mabang_account_id', 'erp_account_id');
            $table->renameColumn('mabang_access_token', 'erp_access_token');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('erp_name');
            $table->renameColumn('erp_account_id', 'mabang_account_id');
            $table->renameColumn('erp_access_token', 'mabang_access_token');
        });
    }
}
