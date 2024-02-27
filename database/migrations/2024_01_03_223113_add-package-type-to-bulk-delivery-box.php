<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->string('package_type')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropColumn('package_type');
        });
    }
};
