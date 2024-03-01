<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouse_bind_channels', function (Blueprint $table) {
            // 把 channel_key 字段长度变更为 100
            $table->string('channel_key', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_bind_channels', function (Blueprint $table) {
            $table->string('channel_key', 30)->change();
        });
    }
};
