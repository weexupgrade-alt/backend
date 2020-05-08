<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class MoveTrackingToReturnPlanBox extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->dropColumn('trackingNumber');
        });
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->string('trackingNumber')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->string('trackingNumber')->nullable();
        });

        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('trackingNumber');
        });
    }
}
