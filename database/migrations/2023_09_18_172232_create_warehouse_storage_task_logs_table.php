<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('warehouse_storage_task_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->unsignedBigInteger('task_id');
            $table->json('meta');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_storage_task_logs');
    }
};
