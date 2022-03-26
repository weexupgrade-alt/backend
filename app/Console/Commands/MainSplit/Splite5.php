<?php

namespace App\Console\Commands\MainSplit;

use Illuminate\Console\Command;

class Splite5 extends Command
{
    protected $signature = 'splite:5-insert_others';

    protected $description = '把用户无关表写入灰度数据库';

    private $tables = [
//        'users',
//        'commodities', //先全部迁移，因为有依赖到
//        'bulk_commodities', //先全部迁移，因为有依赖到
//        'account_charge_orders', 已迁移
//        'addresses', 用不到
        'admin_roles',
        'admin_users',
//        'audits', 先不管
        'batch_outbound_orders',
//        'bulk_commodity_discard_records', 已迁移
//        'bulk_commodity_warehouses', 已迁移已迁移
//        'bulk_outbound_order_deliveries',
//        'bulk_outbound_order_delivery_box_items',
//        'bulk_outbound_order_delivery_boxes',
//        'bulk_outbound_order_delivery_items',
//    下面两个用不到
//        'bulk_outbound_order_delivery_temp_boxes',
//        'bulk_outbound_order_delivery_temp_items',
//    已迁移
//        'bulk_outbound_orders',

        'bulk_packing_materials',

        //储位相关的，全部移过去，去 grey 处理
        'bulk_storage_boxes',
        'bulk_storage_box_items',
        'bulk_storage_histories',
        'bulk_warehouse_storages',
        'bulk_storage_box_maps',

//        'bulk_warehouse_entries',
//        'bulk_warehouse_entry_box_items',
//        'bulk_warehouse_entry_boxes',

//        'charge_details', 数据太多了，先跳过

//        'commodity_categories', 没用到
//        'commodity_warehouses', 已迁移
//        'data_caches',
//        'event_logs', 已废弃
//        'failed_jobs', 跳过
//        'import_tasks', 跳过
//        'inventory_checks', 已废弃，跳过
//        'inventory_logs',  已迁移
        'manifests',
//        'model_logs',
//        'mws_accounts',
//        'oauth_access_tokens',
//        'oauth_auth_codes',
//        'oauth_clients',
//        'oauth_personal_access_clients',
//        'oauth_refresh_tokens',
//        'order_addresses', 已迁移
//        'order_items',  已迁移
//        'outbound_orders',  已迁移
        'packing_materials',
//        'password_resets',
//        'profit_records', //已废弃
//        'reconcile_logs',
//        'reservations', //已迁移
    //     return 系列表，已迁移
//        'return_orders',
//        'return_plan_entries',
//        'return_plan_entry_box_items',
//        'return_plan_entry_boxes',
//        'return_plan_entry_errors',
        'settings',
//        'shopify_tokens', 废弃
        'sms_codes',
//        'state_machine_logs', 数据太大，跳过
//        'statistical_data', 用不到
//        'support_tickets',已迁移
        'timing_tasks',
//        'user_arrearage_notices',
//        'user_bills', 已废弃，跳过
//        'user_employee_roles', 废弃
//        'user_employees', 废弃
//        'user_manager_profits',  已废弃
//        'user_statement_records',  已废弃
//        'user_statements',  废弃
// 已通过删除迁移
//        'warehouse_entries',
//        'warehouse_entry_box_items',
//        'warehouse_entry_boxes',
//        'warehouse_handle_items',

        'warehouse_storage_rakes',
        'warehouse_storage_stacks',
        'warehouses',
//        'wx_users',
    ];


    public function handle()
    {
        foreach ($this->tables as $table) {
            if ($table == 'warehouse_storage_stacks') {
                $items = \DB::table($table)->get();
                foreach ($items as $item) {
                    $data = [];
                    foreach ($item as $key => $value) {
                        if (is_array($item->$key)) {
                            $data[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
                        } else {
                            $data[$key] = $value;
                        }
                    }
                    \DB::connection("pg_grey")->table($table)->insert($data);
                }
            } else {
                \DB::table($table)->chunkById(1000, function ($items) use ($table) {
                    $batch = [];
                    foreach ($items as $item) {
                        $data = [];
                        foreach ($item as $key => $value) {
                            if (is_array($item->$key)) {
                                $data[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
                            } else {
                                $data[$key] = $value;
                            }
                        }
                        $batch[] = $data;
                    }
                    \DB::connection("pg_grey")->table($table)->insert($batch);
                });
            }

        }
    }
}
