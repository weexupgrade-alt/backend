<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class DropReturnPlanEntryErrorBarCodes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists('return_plan_entry_error_bar_codes');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::create('return_plan_entry_error_bar_codes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('error_id');
            $table->string('barcode');
            $table->timestamps();
        });
    }
}
