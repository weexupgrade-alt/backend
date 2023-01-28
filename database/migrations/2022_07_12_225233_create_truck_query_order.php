<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTruckQueryOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('truck_query_orders', function (Blueprint $table) {
            $table->id();
            $table->string('querySN')->index();
            $table->bigInteger('userId')->unsigned();
            $table->bigInteger('adminId')->unsigned()->nullable();
            $table->string('country');
            $table->string('state');
            $table->string('city');
            $table->string('zipcode');
            $table->string('address');
            $table->string('containerStandard');
            $table->string('warehouseId')->nullable();
            $table->boolean('isDangerous')->default(false);
            $table->enum('liveOrDrop', ['live','drop'])->default('live');
            $table->enum('status', ['draft','quering','auto_responsed','answered','used','outdated'])->default('draft');
            $table->decimal('weight')->default(0)->comment('kg');
            $table->decimal('drayage')->default(0);
            $table->tinyInteger('entryCount')->default(1);
            $table->timestampTz('predictedDeliveryStart');
            $table->timestampTz('predictedDeliveryEnd');
            $table->string('dock')->nullable();
            $table->timestampTz('validBefore')->nullable();
            $table->timestampsTz();
            $table->foreign('userId')->references('id')->on('users');
            $table->foreign('adminId')->references('id')->on('admin_users');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('truck_query_orders');
    }
}
