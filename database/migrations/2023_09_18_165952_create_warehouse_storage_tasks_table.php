<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('warehouse_storage_tasks', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->string('status');
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('commodity_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->integer('count');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_storage_tasks');
    }
};
