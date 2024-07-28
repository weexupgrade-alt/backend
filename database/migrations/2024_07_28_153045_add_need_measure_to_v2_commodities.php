<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNeedMeasureToV2Commodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('v2_commodities', function (Blueprint $table) {
            $table->boolean('need_measure')->default(false)->comment('是否需要测量');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_commodities', function (Blueprint $table) {
            $table->dropColumn('need_measure');
        });
    }
}
