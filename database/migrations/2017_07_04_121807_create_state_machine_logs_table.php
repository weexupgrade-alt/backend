<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateStateMachineLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('state_machine_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->string('from')->index();
            $table->string('to')->index();
            $table->unsignedInteger('logable_id')->index();
            $table->string('logable_type')->index();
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
        Schema::dropIfExists('state_machine_logs');
    }
}
