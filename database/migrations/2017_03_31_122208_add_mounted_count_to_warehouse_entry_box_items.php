<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddMountedCountToWarehouseEntryBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
      Schema::table('warehouse_entry_box_items', function (Blueprint $table) {
        //已上架数量
        $table->integer('mounted_count')->default(0);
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
        $table->dropColumn('mounted_count');
      });
    }
}
