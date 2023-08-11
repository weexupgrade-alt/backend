<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->boolean('is_inbound_first')->default(false);
            $table->string('currency', 5)->default('USD')->comment('多币种参数');
        });
    }

    public function down(): void
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('is_inbound_first');
            $table->dropColumn('currency');
        });
    }
};
