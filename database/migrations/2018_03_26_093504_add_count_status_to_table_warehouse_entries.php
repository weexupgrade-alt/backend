<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddCountStatusToTableWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->integer('count_status')->after('box_count')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('count_status');
        });
    }
}
