<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddStandardRemarkToTruckQueryOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->mediumText('standard_remark')->nullable()->comment('其他柜型备注');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_query_orders', function (Blueprint $table) {
            $table->dropColumn('standard_remark');
        });
    }
}
