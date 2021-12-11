<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 大宗入库，增加上架时间
 */
class AddPutOnAtToBulk extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dateTime('put_on_at')->nullable()->comment("上架时间");
        });
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->dateTime('put_on_at')->nullable()->comment("上架时间");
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
            $table->dropColumn('put_on_at');
        });
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->dropColumn('put_on_at');
        });
    }
}
