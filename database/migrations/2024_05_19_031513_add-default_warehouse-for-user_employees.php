<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('default_warehouse')->nullable()->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('user_employees', function (Blueprint $table) {
            $table->dropColumn('default_warehouse');
        });
    }
};
