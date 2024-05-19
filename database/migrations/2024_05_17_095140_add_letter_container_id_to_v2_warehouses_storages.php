<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLetterContainerIdToV2WarehousesStorages extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->string('letter_container_id')->nullable()->comment('字母前缀储位编号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->dropColumn('letter_container_id');
        });
    }
}
