<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBinIdAndLabelSnToRobotOrderJobs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('robot_order_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('bin_id')->nullable()->index()->comment('料格id');
            $table->string('label_sn')->index()->nullable()->comment('料格编号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('robot_order_jobs', function (Blueprint $table) {
            //
        });
    }
}
