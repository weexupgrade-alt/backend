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
        Schema::table('admin_users', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('app_code_logins', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('email_codes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('external_short_links', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('import_tasks', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('profit_records', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('reconcile_logs', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('statistical_data', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('wx_users', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('app_code_logins', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('email_codes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('external_short_links', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('import_tasks', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('profit_records', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('reconcile_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('statistical_data', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('wx_users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
