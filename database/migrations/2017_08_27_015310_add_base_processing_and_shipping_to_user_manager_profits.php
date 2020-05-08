<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddBaseProcessingAndShippingToUserManagerProfits extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->dropColumn('profit');
        });
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->string('price_table')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->dropColumn('price_table');
        });
        Schema::table('user_manager_profits', function (Blueprint $table) {
            $table->string('profit');
        });
    }
}
