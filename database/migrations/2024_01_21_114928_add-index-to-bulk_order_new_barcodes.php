<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bulk_outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->dropIndex('item_id');
        });
    }
};
