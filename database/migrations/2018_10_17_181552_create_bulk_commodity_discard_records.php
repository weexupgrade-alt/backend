<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkCommodityDiscardRecords extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_commodity_discard_records', function (Blueprint $table) {
            $table->increments('id');
            $table->string('entry_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->string('barCode')->nullable();
            $table->string('container')->nullable();
            $table->string('tracking')->nullable();
            $table->integer('number')->nullable();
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
        Schema::dropIfExists('user_arrearage_notices');
    }
}
