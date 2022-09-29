<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFirstEntryToCommodities extends Migration
{
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->boolean('first_entry')->default(true)->comment("是否是第一次头程上架，true-是，false-不是");
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->boolean('first_entry')->default(true)->comment("是否是第一次头程上架，true-是，false-不是");
        });
    }

    public function down()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->dropColumn('first_entry');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->dropColumn('first_entry');
        });
    }
}
