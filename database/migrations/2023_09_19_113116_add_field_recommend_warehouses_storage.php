<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('recommend_warehouses_storage', function (Blueprint $table) {
            $table->bigInteger('warehouses_storages_id')->default(0)->comment('储位id');
            $table->bigInteger('container_id')->comment('储位编号')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('recommend_warehouses_storage', function (Blueprint $table) {
            $table->dropColumn('warehouses_storages_id');
        });
    }
};
