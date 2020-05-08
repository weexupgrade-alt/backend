<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddLowerThanToCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->integer('lower_than')->nullable();
        });

        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->integer('lower_than')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->dropColumn('lower_than');
        });

        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->dropColumn('lower_than');
        });
    }
}
