<?php

use App\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->string('storage_area')->comment('存储区域')->default(Warehouse::AREA_RACK);
        });
    }

    public function down(): void
    {
        Schema::table('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->dropColumn('storage_area');
        });
    }
};
