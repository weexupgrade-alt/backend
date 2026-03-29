<?php
// phpcs:ignoreFile
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('hybrid_picking_order_job_event_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_id')->nullable()->comment('管理员ID');
            $table->string('request_source')->nullable()->comment('请求来源：Web / App / Console ');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('hybrid_picking_order_job_event_logs', function (Blueprint $table) {
            $table->dropColumn('admin_id');
            $table->dropColumn('request_source');
        });
    }
};
