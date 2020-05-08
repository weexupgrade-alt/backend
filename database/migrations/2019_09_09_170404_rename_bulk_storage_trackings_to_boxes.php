<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class RenameBulkStorageTrackingsToBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('bulk_storage_trackings', 'bulk_storage_boxes');
        Schema::rename('bulk_storage_tracking_items', 'bulk_storage_box_items');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::rename('bulk_storage_boxes', 'bulk_storage_trackings');
        Schema::rename('bulk_storage_box_items', 'bulk_storage_tracking_items');
    }
}
