<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRealCountForBulkEntryBoxItem extends Migration
{
    public function up()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->integer('real_count')->default(0);
        });
    }

    public function down()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropColumn('real_count');
        });
    }
}
