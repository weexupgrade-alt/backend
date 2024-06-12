<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAllowTypeToV2WarehousesStorages extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->string('allow_type')->default('all')->comment('允许的操作类型:all/全部,putaway/上架,outbound/下架');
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
            $table->dropColumn('allow_type');
        });
    }
}
