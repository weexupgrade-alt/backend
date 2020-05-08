<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkWarehouseEntryBoxItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('count')->unsigned();
            $table->integer('commodity_id')->unsigned();
            $table->foreign('commodity_id')->references('id')->on('bulk_commodities');

            $table->integer('box_id')->unsigned();
            $table->foreign('box_id')->references('id')->on('bulk_warehouse_entry_boxes');
            $table->integer('mounted_count')->default(0);

            $table->string('state')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bulk_warehouse_entry_box_items');
    }
}
