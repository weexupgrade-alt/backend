<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateOutboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('outbound_orders', function (Blueprint $table) {
            $table->increments('id');
            $table->string('orderId')->unique();
            $table->string('shipping_channel_key')->nullable();
            $table->string('tracking_no')->nullable();
            $table->string('ref_no')->nullable();
            $table->enum('package_type', ['package', 'document'])->default('package');
            $table->string('state')->default('draft');
            $table->enum('type', ['business', 'residential'])->default('residential');
            $table->decimal('weight')->nullable();
            $table->text('remark')->nullable();
            $table->json('meta')->nullable();

            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users');
            $table->integer('batch_id')->unsigned()->nullable();
            $table->foreign('batch_id')->references('id')->on('batch_outbound_orders');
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
        Schema::dropIfExists('outbound_orders');
    }
}
