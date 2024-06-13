<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->string('sort_area')->nullable()->index()->comment('拣货区域：流通区/rack,密集区/stack,混合/mix');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('sort_area');
        });
    }
};
