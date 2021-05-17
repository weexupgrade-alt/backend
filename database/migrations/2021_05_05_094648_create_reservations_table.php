<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReservationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->integer('warehouse_id')->default(1);
            $table->string('location')->comment('储位');
            $table->string('note');
            $table->string('order_id')->comment('预约小包大宗订单id');
            $table->timestamp('start_at')->comment('预约开始时间')->nullable();
            $table->timestamp('end_at')->comment('预约结束时间')->nullable();
            $table->softDeletes();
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
        Schema::dropIfExists('reservations');
    }
}
