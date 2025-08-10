<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class  extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->timestamp('tracking_at')->nullable()->comment('签收填写tracking时间');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {

        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->dropColumn('tracking_at');
        });
    }
};
// @codingStandardsIgnoreEnd
