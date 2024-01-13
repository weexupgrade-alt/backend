<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSortWithToBatchOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->enum('sort_with', ['robot','manual'])->default('manual')->comment('拣货方式：机器人/人工');
            $table->enum('sort_area', ['rack','stack','mix'])->default('rack')->nullable()->comment('拣货区域：流通区/rack,密集区/stack,混合/mix');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('sort_with');
        });
    }
}
