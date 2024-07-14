<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->boolean('is_transport')->default(false)->comment('是否转运');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_entries_stocktake', function (Blueprint $table) {
            $table->dropColumn('is_transport');
        });
    }
};
