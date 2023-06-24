<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterTruckInboundOrdersContainerNumber extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->string('container_number')->nullable()->change();
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->string('container_number')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_inbound_orders', function (Blueprint $table) {
            $table->string('container_number')->nullable(false)->change();
        });
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->string('container_number')->nullable(false)->change();
        });
    }
}
