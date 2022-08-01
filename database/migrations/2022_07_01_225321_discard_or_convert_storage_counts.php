<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DiscardOrConvertStorageCounts extends Migration
{
    public function up()
    {
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->renameColumn('storage_count', 'deprecated_storage_count');
        });

        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->renameColumn('storage_count', 'total_mounted_count');
        });
    }

    public function down()
    {
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->renameColumn('deprecated_storage_count', 'storage_count');
        });

        Schema::table('bulk_commodity_warehouses', function (Blueprint $table) {
            $table->renameColumn('total_mounted_count', 'storage_count');
        });
    }
}
