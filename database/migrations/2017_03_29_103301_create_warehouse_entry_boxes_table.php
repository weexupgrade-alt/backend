<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateWarehouseEntryBoxesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_entry_boxes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('boxId');

            $table->integer('entry_id')->unsigned();
            $table->foreign('entry_id')->references('id')->on('warehouse_entries');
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
        Schema::dropIfExists('warehouse_entry_boxes');
    }
}
