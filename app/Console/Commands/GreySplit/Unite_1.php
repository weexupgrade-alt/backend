<?php

namespace App\Console\Commands\GreySplit;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Unite_1 extends Command
{
    protected $signature = 'unite:1_others';

    protected $description = '合并数据回主服务，1-其他表';

    private $tables = [
        'account_charge_orders',
        'addresses',
        'admin_roles',
        'admin_users',
//        'audits',
        'batch_outbound_orders',
        'bulk_commodities',
        'bulk_commodity_discard_records',
        'bulk_commodity_warehouses',
        'bulk_outbound_order_deliveries',
        'bulk_outbound_order_delivery_box_items',
        'bulk_outbound_order_delivery_boxes',
        'bulk_outbound_order_delivery_items',
        'bulk_outbound_order_delivery_temp_boxes',
        'bulk_outbound_order_delivery_temp_items',
        'bulk_outbound_orders',
        'bulk_packing_materials',
        'bulk_storage_box_items',
        'bulk_storage_box_maps',
        'bulk_storage_boxes',
//        'bulk_storage_histories',
        'bulk_warehouse_entries',
        'bulk_warehouse_entry_box_items',
        'bulk_warehouse_entry_boxes',
//        'bulk_warehouse_storages',
        'charge_details',
        'commodities',
        'commodity_categories',
        'commodity_warehouses',
        'data_caches',
        'event_logs',
        'failed_jobs',
        'import_tasks',
        'inventory_checks',
        'inventory_logs',
        'manifests',
//        'migrations',
        'model_logs',
        'mws_accounts',
//        'oauth_access_tokens',
//        'oauth_auth_codes',
//        'oauth_clients',
//        'oauth_personal_access_clients',
//        'oauth_refresh_tokens',
        'order_addresses',
        'order_items',
        'outbound_orders',
        'packing_materials',
        'password_resets',
        'profit_records',
        'reconcile_logs',
        'reservations',
        'return_orders',
        'return_plan_entries',
        'return_plan_entry_box_items',
        'return_plan_entry_boxes',
        'return_plan_entry_errors',
        'settings',
        'shopify_tokens',
        'sms_codes',
        'state_machine_logs',
        'statistical_data',
        'support_tickets',
        'timing_tasks',
        'user_arrearage_notices',
        'user_bills',
        'user_employee_roles',
        'user_employees',
        'user_manager_profits',
        'user_statement_records',
        'user_statements',
        'users',
        'warehouse_entries',
        'warehouse_entry_box_items',
        'warehouse_entry_boxes',
        'warehouse_handle_items',
//        'warehouse_storage_rakes',
//        'warehouse_storage_stacks',
        'warehouses',
        'wx_users',
    ];

    public function handle()
    {
        echo "开始 Grey 数据合并回 Main \n";
        $log = "unite_1_others";
        Helper::writeLog($log, "开始 Grey 数据合并回 Main \n");

        //1，先把不涉及新仓租的表，写入到新仓库
        foreach ($this->tables as $table){

            if ($table == "failed_jobs"){
                $items = DB::table($table)->where("failed_at",">=", config("others.migrate_time"))->get()->toArray();
            }else{
                $items = DB::table($table)->where("created_at",">=", config("others.migrate_time"))->get()->toArray();
            }

            if (count($items) == 0 ){
                Helper::writeLog($log, "当前表没有新增数据，跳过 $table");
                continue;
            }

            //检查数据是否重复
            foreach ($items as $item){
                $exist = DB::connection("pgsql_main")->table($table)->where('id', $item['id'])->get();
                if ($exist){
                    $json = json_encode($exist);
                    echo "发现重复数据 \n" . $json;
                    Helper::writeLog($log, "发现重复数据 $json ");
                    exit;
                }
            }

            DB::connection("pgsql_main")->transaction(function () use ($table,$items,$log) {
                Helper::writeLog($log, json_encode($items,JSON_UNESCAPED_UNICODE));
                DB::connection("pgsql_main")->table($table)->insert($items);
            });

            echo "合并表 $table 成功 \n";
            Helper::writeLog($log, "合并表 $table 成功");
        }
    }
}
