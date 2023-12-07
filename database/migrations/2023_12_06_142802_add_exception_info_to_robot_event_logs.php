<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddExceptionInfoToRobotEventLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_event_logs', function (Blueprint $table) {
            $table->boolean('is_exception')->default(false)->comment('是否异常');
            $table->string('exception_code')->nullable()->comment('异常编号');
            $table->string('exception_reason')->nullable()->comment('异常原因');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('robot_event_logs', function (Blueprint $table) {
            //
        });
    }
}
