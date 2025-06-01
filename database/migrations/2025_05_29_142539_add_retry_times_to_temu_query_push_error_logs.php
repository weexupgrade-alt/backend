<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRetryTimesToTemuQueryPushErrorLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('temu_query_push_error_logs', function (Blueprint $table) {
            $table->unsignedInteger('retry_times')->default(0)->comment('重试次数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('temu_query_push_error_logs', function (Blueprint $table) {
            $table->dropColumn('retry_times');
        });
    }
}
