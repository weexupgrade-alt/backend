<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddContainerIdToCommodityDiscardRecords extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodity_discard_records', function (Blueprint $table) {
            $table->bigInteger('container_id')->nullable()->index()->comment('储位id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodity_discard_records', function (Blueprint $table) {
            $table->dropColumn('container_id');
        });
    }
}
