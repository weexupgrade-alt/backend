<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTruckDeliveryOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('truck_delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->string('deliverySN')->index();
            $table->bigInteger('queryId')->index();
            $table->bigInteger('adminId')->unsigned()->nullable();
            $table->bigInteger('userId')->unsigned();
            $table->string('email');
            $table->enum('state', ['draft','submitted','appointed','loaded','delivered','unloaded','returned','finished','uncharged'])->default('draft');
            $table->json('deliveryFiles')->nullable();
            $table->json('chargeTable')->nullable();
            $table->string('dourl')->nullable();
            $table->timestampTz('arrivedAt')->nullable();
            $table->timestampTz('shipUnloadAt')->nullable();
            $table->timestampTz('freeChargeUntil')->nullable();
            $table->timestampsTz();
            $table->foreign('queryId')->references('id')->on('truck_query_orders');
            $table->foreign('userId')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('truck_delivery_orders');
    }
}
