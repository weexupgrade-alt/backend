<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeModelLogsContainerId extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('container_id', 500)->change();
            $table->string('container', 500)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('container_id', 500)->change();
            $table->string('container', 500)->change();
        });
    }
}
