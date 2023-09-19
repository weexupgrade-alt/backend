<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouses_storages_id')->comment("储位ID");
        });

        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('from_warehouses_storages_id')->comment("来源储位ID");
            $table->unsignedBigInteger('to_warehouses_storages_id')->comment("目标储位ID");
        });

    }

    public function down(): void
    {
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->dropColumn('warehouses_storages_id');
        });

        Schema::table('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->dropColumn('from_warehouses_storages_id');
            $table->dropColumn('to_warehouses_storages_id');
        });
    }
};
