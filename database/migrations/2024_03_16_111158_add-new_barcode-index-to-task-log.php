<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("CREATE INDEX warehouse_storage_task_logs_meta_new_bar_code ON warehouse_storage_task_logs ((meta->>'new_barCode'))");
    }

    public function down(): void
    {
        DB::statement("DROP INDEX IF EXISTS warehouse_storage_task_logs_meta_new_bar_code");
    }
};
