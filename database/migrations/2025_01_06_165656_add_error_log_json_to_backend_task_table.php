<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddErrorLogJsonToBackendTaskTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('backend_task', function (Blueprint $table) {
            $table->jsonb('error_log_json')->nullable()->comment('错误日志 JSONB 数据');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('backend_task', function (Blueprint $table) {
            $table->dropColumn('error_log_json');
        });
    }
}
