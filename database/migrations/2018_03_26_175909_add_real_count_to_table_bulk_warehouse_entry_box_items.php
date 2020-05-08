<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddRealCountToTableBulkWarehouseEntryBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            //$table->integer('real_count')->after('mounted_count')->default(0);

        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropColumn('real_count');
        });
    }
}
