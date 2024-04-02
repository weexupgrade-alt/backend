<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexToEntryBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->index('commodity_id');
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->index('commodity_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
        });
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropIndex(['commodity_id']);
        });
    }
}
