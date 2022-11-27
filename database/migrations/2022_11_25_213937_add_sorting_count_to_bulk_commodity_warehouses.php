<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->integer('sorting_count')->default(0);
        });
    }

    public function down()
    {
        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->dropColumn('sorting_count');
        });
    }
};
