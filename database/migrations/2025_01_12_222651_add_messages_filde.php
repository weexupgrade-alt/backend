<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('order_no')->nullable()->comment('订单号');
            $table->string('SKU')->nullable()->comment('SKU');
            $table->string('tracking_no')->nullable()->comment('追踪号');
            $table->string('barcode')->nullable()->comment('条码');
            $table->string('original_barcode')->nullable()->comment('原始条码');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['order_on', 'SKU', 'tracking_no', 'barcode', 'original_barcode']);
        });
    }
};
