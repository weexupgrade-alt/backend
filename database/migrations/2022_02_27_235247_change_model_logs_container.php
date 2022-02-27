<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeModelLogsContainer extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('container_id', 10240)->change();
            $table->string('container', 10240)->change();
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
            $table->string('container_id',1024)->change();
            $table->string('container', 1024)->change();
        });
    }
}
