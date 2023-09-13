<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WarehousesStoragesAddAreaField extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->string('storage_area', 255)->nullable()->comment('区域类型（流通区，密集区）');
            $table->integer('maxcount')->default(0)->comment('最大数量');
            $table->boolean('is_full')->default(false)->comment('是否占满');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
           $table->dropColumn(['storage_area', 'maxcount', 'is_full']);
        });
    }
}
