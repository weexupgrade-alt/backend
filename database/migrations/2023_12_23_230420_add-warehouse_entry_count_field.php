<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->integer('item_count')->default(0);
            $table->integer('item_mounted_count')->default(0);
            $table->integer('item_real_count')->default(0);
        });

        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->integer('item_count')->default(0);
            $table->integer('item_mounted_count')->default(0);
            $table->integer('item_real_count')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('item_count');
            $table->dropColumn('item_mounted_count');
            $table->dropColumn('item_real_count');
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('item_count');
            $table->dropColumn('item_mounted_count');
            $table->dropColumn('item_real_count');
        });
    }
};
