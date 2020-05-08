<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddActualWeightToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function(Blueprint $table) {
            $table->decimal('actual_weight', 9, 1)->nullable();
            $table->decimal('actual_length', 9, 1)->nullable();
            $table->decimal('actual_width', 9, 1)->nullable();
            $table->decimal('actual_height', 9, 1)->nullable();

            //额外收费项目
            $table->json('additional_charges')->nullable();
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
          $table->dropColumn('actual_weight');
          $table->dropColumn('actual_length');
          $table->dropColumn('actual_width');
          $table->dropColumn('actual_height');

          $table->dropColumn('additional_charges');
      });
    }
}
