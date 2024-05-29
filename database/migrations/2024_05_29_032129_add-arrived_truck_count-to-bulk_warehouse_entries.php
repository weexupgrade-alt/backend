<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->integer('arrived_truck_count')->nullable()->default(0)->comment('实到卡板数');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->dropColumn('arrived_truck_count');
        });
    }
};
