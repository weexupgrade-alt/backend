<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->boolean('is_inbound_first')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('is_inbound_first');
        });
    }
};
