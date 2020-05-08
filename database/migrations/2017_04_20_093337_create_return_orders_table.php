<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateReturnOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('return_orders', function (Blueprint $table) {
            $table->increments('id');
            $table->string('orderId')->unique();
            $table->json('price_table')->nullable();
            $table->string('label_image_url')->nullable();
            $table->string('tracking_no')->nullable();
            $table->boolean('label_fetched')->default(false);
            $table->string('state');
            $table->string('shipping_channel_key');
            $table->string('ref_no')->nullable();
            $table->enum('package_type', ['package', 'document'])->default('package');
            $table->text('remark')->nullable();
            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users');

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
        Schema::dropIfExists('return_orders');
    }
}
