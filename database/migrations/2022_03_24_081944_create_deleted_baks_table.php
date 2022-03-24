<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDeletedBaksTable extends Migration
{
    public function up()
    {
        Schema::create('deleted_baks', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned();
            $table->string('table_name');
            $table->bigInteger('user_id');
            $table->text('data');
            $table->timestamps();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('deleted_baks');
    }
}
