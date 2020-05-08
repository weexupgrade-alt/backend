<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddFetchedLabelToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function(Blueprint $table) {
            $table->boolean('label_fetched')->default('false');
            $table->json('label_response')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function(Blueprint $table) {
            $table->dropColumn('label_fetched');
            $table->dropColumn('label_response');
        });
    }
}
