<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('return_orders', function (Blueprint $table) {
            DB::statement("ALTER TABLE return_orders DROP CONSTRAINT IF EXISTS return_orders_package_type_check;");
        });
    }

    public function down(): void
    {
        Schema::table('return_orders', function (Blueprint $table) {
            DB::statement("ALTER TABLE return_orders ADD CONSTRAINT return_orders_package_type_check CHECK (package_type IN ('package', 'document'));");
        });
    }
};
