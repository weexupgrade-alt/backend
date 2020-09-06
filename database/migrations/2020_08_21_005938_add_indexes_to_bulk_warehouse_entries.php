<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexesToBulkWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->index('entry_id');
        });
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->index('box_id');
        });
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->index('entry_id');
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->index('box_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entry_boxes', function (Blueprint $table) {
            $table->dropIndex(['entry_id']);
        });
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropIndex(['box_id']);
        });
        Schema::table('bulk_warehouse_entry_boxes', function (Blueprint $table) {
            $table->dropIndex(['entry_id']);
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropIndex(['box_id']);
        });
    }
}
