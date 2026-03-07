<?php

namespace Database\Seeders;

use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 本地开发填充基础数据
 */
// @codingStandardsIgnoreStart
class TestingSeeder extends Seeder
{
    public function run(): void
    {
        // 0 ，检查环境
        if (env('APP_ENV') != 'testing') {
            dd("请确保在本地执行");
        }
        $year = date('Y');
        DB::statement("CREATE TABLE IF NOT EXISTS public.audits_{$year} (
            id serial4 NOT NULL,
            user_type varchar(255) NULL,
            user_id int8 NULL,
            event varchar(255) NOT NULL,
            auditable_type varchar(255) NOT NULL,
            auditable_id varchar(255) NOT NULL,
            old_values text NULL,
            new_values text NULL,
            url text NULL,
            ip_address inet NULL,
            user_agent varchar(1024) NULL,
            tags varchar(255) NULL,
            created_at timestamp(0) NULL,
            updated_at timestamp(0) NULL
        );");

        // 1,创建一个仓库
        DB::table('warehouses')->insertOrIgnore([
            'id' => 1,
            'phone' => 7739402691,
            'postal_code' => 60632,
            'state' => "IL",
            'city' => 'Chicago',
            'street1' => '4101',
            'street2' => ' W 42nd  Pl',
            'contact_name' => 'PAC_IL',
            'has_truck_service' => true,
            'has_robot_service' => true,
            'has_hybrid_picking' => true,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'country' => 'US',
            'code' => 'IL1',
            'type' => 'official',
            'gmt_offset' => 'Etc/GMT+6',
            'currency' => 'USD',
        ]);

        DB::table('warehouses')->insertOrIgnore([
            'id' => 2,
            'phone' => 7739402691,
            'postal_code' => 60632,
            'state' => "CA",
            'city' => 'Chicago',
            'street1' => '4101',
            'street2' => ' W 42nd  Pl',
            'contact_name' => 'PAC_IL',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'country' => 'US',
            'code' => 'CA9',
            'type' => 'official',
            'gmt_offset' => 'gmt-6'
        ]);

        // 2,创建一个用户
        DB::table('users')->insertOrIgnore([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'email_verify' => true,
            'confirmed_clause' => true,
            'can_use_direct_order' => true,
            'can_use_return_plan' => true,
            'can_use_check_repair' => true,
            'can_use_truck_service' => true,
            'support_tickets' => true,
            'can_claim' => true,
            'password' => Hash::make('test_user'),
            'remember_token' => str_random(10),
            "mobile_country_code" => 86,
            "phone" => "13333333333",
            "mobile" => "13333333333",
            "address" => "test address",
            "balance" => 100,
            "credit" => 100,
        ]);

        // 3，创建一个角色
        DB::table('admin_roles')->insertOrIgnore([
            'id' => 1,
            'name' => '超级管理',
            'description' => '',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        DB::table('admin_roles')->insertOrIgnore([
            'id' => 2,
            'name' => '测试管理员角色',
            'description' => '',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // 4, 创建管理员
        DB::table('admin_users')->insertOrIgnore([
            'id' => 1,
            'name' => 'deep',
            'username' => 'deepdevelop',
            'password' => Hash::make('deeppass'),
            'remember_token' => null,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'role_id' => 1,
            'parent_admin_id' => null,
            'default_warehouse' => 1
        ]);

        DB::table('admin_users')->insertOrIgnore([
            'id' => 2,
            'name' => 'test',
            'username' => 'test',
            'password' => Hash::make('deeppass'),
            'remember_token' => null,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'role_id' => 2,
            'parent_admin_id' => null,
            'default_warehouse' => 2
        ]);
        // 5, 创建几个储位
        for ($i = 1; $i <= 100; $i++) {
            WarehouseStorage::withoutEvents(function () use ($i) {
                if ($i <= 50) {
                    WarehouseStorage::create([
                        'container_id' => $i,
                        'warehouse_id' => 1,
                        'storage_area' => Warehouse::AREA_RACK,
                        'maxcount' => 1000,
                        'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                        'allow_type' => 'all',
                        'layer' => 1,
                    ]);
                } else {
                    WarehouseStorage::create([
                        'container_id' => $i,
                        'warehouse_id' => 1,
                        'storage_area' => Warehouse::AREA_STACK,
                        'maxcount' => 1000,
                        'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                        'allow_type' => 'all',
                        'layer' => 1,
                    ]);
                }
            });
        }

        // 从 admin_permissions 配置文件，初始化权限数据
        Artisan::call('one:release:acl:import-admin-permissions-to-database');

        // 根据渠道数据库配置， 以及项目内的 分区表价格表文件，来生成渠道分区表价格表偏远地区附加费表数据库内容
        Artisan::call('one:release:shipping:init-shipping-zone-and-price-table', [
            '--type' => 'create'
        ]);
        Artisan::call('one:release:shipping:init-shipping-remote-extra-table', [
            '--type' => 'create'
        ]);

        // 6, 绑定仓库渠道
        $channels = [
            'DHL_EC_EXP_PLUS',
            'DHL_EC_MAX',
            'DHL_PACKET_INT_PKY',
            'DHL_PARCEL_INT_DIRECT_PLT',
            'DHL_PARCEL_INT_STANDARD_PLY',
            'ZIPTO_EXP_PLUS_SP',
            'ZIPTO_LTWT',
            'ZIPTO_PS',
            'ZIPTO_USPS',
            'UPS_CAD_GRD',
            'UNIUNI',
            'UNIUNI_PLUS',
            'FedEx_GRD',
            'E-PAQ-SELECT',
            'UPS_2_DAY_AIR',
            'UPS_Mail_Innovations_Return',
            'FedEx_GRD_LARGE',
            'PAC_SS',
            'ZIPTO_HD_LTL',
            'DHL_EC_EXP',
            'E-PAQ-PLUS',
            'E-PAQ-STANDARD',
            'USPS_FC_PACKAGE',
            'USPS_PM',
            'USPS_PM_FR_LB',
            'ZIPTO_EXP_PLUS',
            'POST_CAD',
            'ZIPTO_EXP',
            'UPS_GRD',
            'truck',
        ];
        $warehouses = [1, 2];
        $supportedTypes = json_encode([
            'outbound_order',
            'customer_label',
            'bill_to_third',
            'transfer',
        ]);

        foreach ($warehouses as $warehouseId) {
            foreach ($channels as $channel) {
                DB::table('warehouse_shipping_channels')->insertOrIgnore([
                    'warehouse_id' => $warehouseId,
                    'channel_key' => $channel,
                    'status' => true,
                    'is_support_outbound_create' => true,
                    'is_support_return_create' => true,
                    'supported_outbound_types' => $supportedTypes,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
            }
        }
    }
}
// @codingStandardsIgnoreEnd
