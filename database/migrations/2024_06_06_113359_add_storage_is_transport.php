<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->boolean('is_transport')->default(false)->comment('是否转运储位');
        });
    }

    public function down(): void
    {
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->dropColumn(['is_transport']);
        });
    }
};
