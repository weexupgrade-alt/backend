<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateEmailCodesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('email_codes', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->string('email');
            $table->string('code');
            $table->bigInteger('user_id')->unsigned()->nullable();
            $table->integer('status')->default(0);
            $table->timestamp('expire_time');
            $table->timestamps();
            $table->index('email');
            $table->index('code');
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('email_codes');
    }
}
