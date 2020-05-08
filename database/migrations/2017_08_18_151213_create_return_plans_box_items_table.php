<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateReturnPlansBoxItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('return_plans', 'return_plan_entries');
        Schema::create('return_plan_entry_boxes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('boxId');

            $table->integer('entry_id')->unsigned();
            $table->foreign('entry_id')->references('id')->on('return_plan_entries');
            $table->timestamps();
        });
        Schema::create('return_plan_entry_box_items', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('count')->unsigned();
            $table->integer('commodity_id')->unsigned();
            $table->foreign('commodity_id')->references('id')->on('bulk_commodities');

            $table->integer('box_id')->unsigned();
            $table->foreign('box_id')->references('id')->on('return_plan_entry_boxes');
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
        Schema::dropIfExists('return_plan_entry_box_items');
        Schema::dropIfExists('return_plan_entry_boxes');
        Schema::rename('return_plan_entries', 'return_plans');

    }
}
