<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehouseCurrency extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });

        Schema::table('packing_materials', function (Blueprint $table) {
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('packing_materials', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
}
