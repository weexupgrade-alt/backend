<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class V2PrefixTableRenameTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //有v2_前缀表名去掉v2_
        Schema::rename('v2_commodity_warehouses', 'commodity_warehouses');
        //由于存在order_logistics，所以需要先把order_logistics改为v1_order_logistics
        Schema::rename('order_logistics', 'v1_order_logistics');
        Schema::rename('v2_order_logistics', 'order_logistics');

        //由于storage_histories表在迁移文件里没有改名成v1_storage_histories，所以需要判断一下
        if (Schema::hasTable('storage_histories') && !Schema::hasTable('v1_storage_histories')) {
            DB::statement("ALTER TABLE storage_histories RENAME TO v1_storage_histories");
        }
        //由于warehouse_entries表在迁移文件里没有改名成v1_warehouse_entries，所以需要判断一下
        if (Schema::hasTable('warehouse_entries') && !Schema::hasTable('v1_warehouse_entries')) {
            DB::statement("ALTER TABLE warehouse_entries RENAME TO v1_warehouse_entries");
        }
        //由于warehouse_entry_boxes表在迁移文件里没有改名成v1_warehouse_entry_boxes，所以需要判断一下
        if (Schema::hasTable('warehouse_entry_boxes') && !Schema::hasTable('v1_warehouse_entry_boxes')) {
            DB::statement("ALTER TABLE warehouse_entry_boxes RENAME TO v1_warehouse_entry_boxes");
        }
        //由于warehouse_entry_box_items表在迁移文件里没有改名成v1_warehouse_entry_box_items，所以需要判断一下
        if (Schema::hasTable('warehouse_entry_box_items') && !Schema::hasTable('v1_warehouse_entry_box_items')) {
            DB::statement("ALTER TABLE warehouse_entry_box_items RENAME TO v1_warehouse_entry_box_items");
        }
        //由于warehouses_put_commodity_batch表在迁移文件里没有改名成v1_warehouses_put_commodity_batch，所以需要判断一下
        if (Schema::hasTable('warehouses_put_commodity_batch') && !Schema::hasTable('v1_warehouses_put_commodity_batch')) {
            DB::statement("ALTER TABLE warehouses_put_commodity_batch RENAME TO v1_warehouses_put_commodity_batch");
        }
        //由于warehouses_put_storage_batch表在迁移文件里没有改名成v1_warehouses_put_storage_batch，所以需要判断一下
        if (Schema::hasTable('warehouses_put_storage_batch') && !Schema::hasTable('v1_warehouses_put_storage_batch')) {
            DB::statement("ALTER TABLE warehouses_put_storage_batch RENAME TO v1_warehouses_put_storage_batch");
        }
        //由于bulk_warehouse_entries表在迁移文件里没有改名成v1_bulk_warehouse_entries，所以需要判断一下
        if (Schema::hasTable('bulk_warehouse_entries') && !Schema::hasTable('v1_bulk_warehouse_entries')) {
            DB::statement("ALTER TABLE bulk_warehouse_entries RENAME TO v1_bulk_warehouse_entries");
        }
        //由于bulk_warehouse_entry_boxes表在迁移文件里没有改名成v1_bulk_warehouse_entry_boxes，所以需要判断一下
        if (Schema::hasTable('bulk_warehouse_entry_boxes') && !Schema::hasTable('v1_bulk_warehouse_entry_boxes')) {
            DB::statement("ALTER TABLE bulk_warehouse_entry_boxes RENAME TO v1_bulk_warehouse_entry_boxes");
        }
        //由于bulk_storage_histories表在迁移文件里没有改名成v1_bulk_storage_histories，所以需要判断一下
        if (Schema::hasTable('bulk_storage_histories') && !Schema::hasTable('v1_bulk_storage_histories')) {
            DB::statement("ALTER TABLE bulk_storage_histories RENAME TO v1_bulk_storage_histories");
        }
        //由于bulk_warehouses_put_storage_batch表在迁移文件里没有改名成v1_bulk_warehouses_put_storage_batch，所以需要判断一下
        if (Schema::hasTable('bulk_warehouses_put_storage_batch') && !Schema::hasTable('v1_bulk_warehouses_put_storage_batch')) {
            DB::statement("ALTER TABLE bulk_warehouses_put_storage_batch RENAME TO v1_bulk_warehouses_put_storage_batch");
        }
        //由于bulk_warehouses_put_commodity_batch表在迁移文件里没有改名成v1_bulk_warehouses_put_commodity_batch，所以需要判断一下
        if (Schema::hasTable('bulk_warehouses_put_commodity_batch') && !Schema::hasTable('v1_bulk_warehouses_put_commodity_batch')) {
            DB::statement("ALTER TABLE bulk_warehouses_put_commodity_batch RENAME TO v1_bulk_warehouses_put_commodity_batch");
        }
        //有v2_前缀表名去掉v2_
        Schema::rename('v2_storage_histories', 'storage_histories');
        Schema::rename('v2_warehouse_entries', 'warehouse_entries');
        Schema::rename('v2_warehouse_entry_box_items', 'warehouse_entry_box_items');
        Schema::rename('v2_warehouse_entry_boxes', 'warehouse_entry_boxes');
        Schema::rename('v2_warehouse_inventory_log_histories', 'warehouse_inventory_log_histories');
        Schema::rename('v2_warehouse_inventory_logs', 'warehouse_inventory_logs');
        Schema::rename('v2_warehouse_putaway_commodity_batches', 'warehouse_putaway_commodity_batches');
        Schema::rename('v2_warehouse_putaway_storage_batches', 'warehouse_putaway_storage_batches');
        Schema::rename('v2_warehouses_storage_box_commodities', 'warehouses_storage_box_commodities');
        Schema::rename('v2_warehouses_storage_boxes', 'warehouses_storage_boxes');
        Schema::rename('v2_warehouses_storages', 'warehouses_storages');

        //直接修改表名
        Schema::rename('account_charge_orders', 'charge_orders');
        Schema::rename('reservations', 'inbound_order_reservations');
        Schema::rename('robot_order_job_picks', 'robot_order_job_pickings');
        Schema::rename('system_notification_record', 'system_notification_records');
        Schema::rename('warehouse_bind_channels', 'warehouse_shipping_channels');
        Schema::rename('warehouse_handle_items', 'data_scope_permissions');
        Schema::rename('warehouses_storage_commodities_backlogs', 'warehouse_storage_commodity_backlogs');

        //表名增加deprecated_前缀
        Schema::rename('user_manager_profits', 'deprecated_user_manager_profits');
        if (Schema::hasTable('user_statement_records')) {
            Schema::rename('user_statement_records', 'deprecated_user_statement_records');
        }
        Schema::rename('user_statements', 'deprecated_user_statements');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
