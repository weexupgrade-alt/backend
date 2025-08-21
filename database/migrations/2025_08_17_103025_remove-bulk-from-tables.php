<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// phpcs:ignoreFile
// 更新表名、 表数据，使得订单不再有【大宗（bulk）】相关标识
return new class extends Migration {
    public function up(): void
    {
        \App\Helper::closePostgresTimeout();
        // bulk_outbound_orders 改为 deprecated_bulk_outbound_orders
        Schema::rename('bulk_outbound_orders', 'deprecated_bulk_outbound_orders');
        // temu_query_bulk_batch_order_lists 改为 temu_query_customer_label_batch_order_lists
        Schema::rename('temu_query_bulk_batch_order_lists', 'temu_query_customer_label_batch_order_lists');
        // temu_query_bulk_batch_orders 改为 temu_query_customer_label_batch_orders
        Schema::rename('temu_query_bulk_batch_orders', 'temu_query_customer_label_batch_orders');

        Schema::rename('temu_query_bulk_scan_forms', 'temu_query_customer_label_scan_forms');

        // 更新表数据： 把 warehouse_storage_commodity_backlogs 中 source 为： bulk_non_transport_order 的记录，都改为 source 为：outbound
        DB::table('warehouse_storage_commodity_backlogs')
            ->where('source', 'bulk_non_transport_order')
            ->update(['source' => 'outbound']);
    }

    public function down(): void
    {
        // 还原表名
        Schema::rename('deprecated_bulk_outbound_orders', 'bulk_outbound_orders');
        Schema::rename('temu_query_customer_label_batch_order_lists', 'temu_query_bulk_batch_order_lists');
        Schema::rename('temu_query_customer_label_batch_orders', 'temu_query_bulk_batch_orders');
        Schema::rename('temu_query_customer_label_scan_forms', 'temu_query_bulk_scan_forms');
    }
};
