<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->string('label_url', 1024)->nullable()->comment('合成的label地址');
        });
    }

    public function down(): void
    {
        Schema::table('batch_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('label_url');
        });
    }
};
