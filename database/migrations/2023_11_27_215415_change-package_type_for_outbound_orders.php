<?php

use App\OutboundOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Laravel 8 中migrate 没有现成方法可以移除 CHECK 约束，所以只能用原生 SQL 语句来实现
        DB::statement("ALTER TABLE outbound_orders DROP CONSTRAINT outbound_orders_package_type_check;");
        // 把所有的 package_type 设置为 nullable ，且默认为 null
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('package_type')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE outbound_orders ADD CONSTRAINT outbound_orders_package_type_check CHECK (package_type IN ('package', 'document'));");
    }
};
