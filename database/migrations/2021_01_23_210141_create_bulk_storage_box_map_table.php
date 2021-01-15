<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBulkStorageBoxMapTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_storage_box_maps', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('bulk_storage_box_id');
            $table->unsignedBigInteger('bulk_warehouse_entry_box_id');
            $table->timestamps();

            $table->index(['bulk_storage_box_id', 'bulk_warehouse_entry_box_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('bulk_storage_box_maps');
    }
}
