<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class TrackingNumberAddIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //create index return_plan_entry_boxes_trackingNumber_index  on return_plan_entry_boxes ("trackingNumber");
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->index('trackingNumber', 'return_plan_entry_boxes_trackingNumber_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropIndex('return_plan_entry_boxes_trackingNumber_index');
        });
    }
}
