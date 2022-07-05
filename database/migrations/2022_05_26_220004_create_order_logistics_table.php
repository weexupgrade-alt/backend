<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOrderLogisticsTable extends Migration
{
    public function up()
    {
        Schema::create('order_logistics', function (Blueprint $table) {
            $table->id();
            $table->morphs('orderable');
            $table->string('channel');
            $table->string('channel_key');
            $table->string('status');
            $table->dateTime('status_time')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('order_logistics');
    }
}
