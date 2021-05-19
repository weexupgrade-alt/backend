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
            $table->integer('warehouse_id');
            $table->string('location')->comment('位置');
            $table->string('note')->nullable();
            $table->string('entryId')->comment('预约小包大宗entryId');
            $table->timestamp('start_at')->comment('预约开始时间');
            $table->timestamp('end_at')->comment('预约结束时间');
            $table->boolean('is_bulk');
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
