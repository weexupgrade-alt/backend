<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkOutboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_outbound_orders', function (Blueprint $table) {
            $table->increments('id');
            $table->string('shipping_channel_key')->nullable()->index();
            $table->string('orderId')->unique();
            $table->string('ref_no')->nullable()->index();
            $table->string('state')->default('draft');

            $table->string('type');
            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users');
            $table->json('meta')->nullable();
            $table->json('price_table')->nullable();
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
        Schema::dropIfExists('bulk_outbound_orders');
    }
}
