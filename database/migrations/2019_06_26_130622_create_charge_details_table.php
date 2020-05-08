<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateChargeDetailsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('charge_details', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->decimal('plan_amount');
            $table->decimal('amount')->nullable();
            $table->dateTime('plan_paid_at');
            $table->dateTime('paid_at')->nullable();
            $table->jsonb('meta')->nullable();
            $table->integer('user_id');
            $table->morphs('chargeable');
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
        Schema::dropIfExists('charge_details');
    }
}
