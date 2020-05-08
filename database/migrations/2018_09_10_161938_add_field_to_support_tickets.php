<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddFieldToSupportTickets extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->string('catgory')->nullable();
            $table->string('subcatgory')->nullable();
            $table->string('order_number')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('serial_number')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropColumn('catgory');
            $table->dropColumn('subcatgory');
            $table->dropColumn('order_number');
            $table->dropColumn('tracking_number');
            $table->dropColumn('serial_number');
        });
    }
}
