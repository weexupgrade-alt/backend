<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddTrackingIdToTrackingItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_tracking_items', function (Blueprint $table) {
            $table->unsignedInteger('tracking_id')->index();
            $table->foreign('tracking_id')->references('id')->on('bulk_storage_trackings')->onDelete('cascade');
            $table->unsignedInteger('mounted_count');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_storage_tracking_items', function (Blueprint $table) {
            $table->dropColumn('tracking_id');
            $table->dropColumn('mounted_count');
        });
    }
}
