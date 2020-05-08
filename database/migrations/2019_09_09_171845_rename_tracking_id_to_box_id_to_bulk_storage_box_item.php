<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class RenameTrackingIdToBoxIdToBulkStorageBoxItem extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->renameColumn('tracking_id', 'box_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->renameColumn('box_id', 'tracking_id');
        });
    }
}
