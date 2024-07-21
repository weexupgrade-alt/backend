<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPlatformBarCodesToUniqueCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('unique_commodities', function (Blueprint $table) {
            $table->text('platformBarCodes')->nullable()->comment('平台barCodes');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('unique_commodities', function (Blueprint $table) {
            $table->dropColumn('platformBarCodes');
        });
    }
}
