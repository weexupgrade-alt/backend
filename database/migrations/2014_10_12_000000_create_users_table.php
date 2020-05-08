<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('password');
            $table->decimal('credit', 9, 2)->default(0);
            $table->string('company')->nullable();
            $table->string('state')->default('unreviewd');
            $table->string('phone')->nullable();
            $table->decimal('balance', 9, 2)->default(0);
            $table->string('address')->nullable();
            $table->string('mobile')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        DB::update("ALTER SEQUENCE users_id_seq RESTART WITH 81000;");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('users');
    }
}
