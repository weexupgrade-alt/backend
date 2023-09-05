<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehouseBindShipping extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_bind_channels', function (Blueprint $table) {
            $table->id();
            $table->integer('warehouse_id')->nullable(false)->unsigned()->comment('仓库id');
            $table->string('channel_key', 30)->nullable(false)->comment('渠道key');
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
        Schema::dropIfExists('warehouse_bind_channels');
    }
}
