<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBulkStorageHistories extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_storage_histories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('container_id');
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->dateTime('held_at');
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'container_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('bulk_storage_histories');
    }
}
