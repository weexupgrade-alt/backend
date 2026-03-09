<?php

namespace Database\Seeders;

use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 本地开发填充基础数据
 */
// @codingStandardsIgnoreStart
class LocalSeeder extends Seeder
{
    public function run()
    {
        // 0 ，检查环境
        if (env('APP_ENV') == 'production') {
            dd("请确保在本地执行");
        }
        // 1,创建一个仓库
        DB::table('warehouses')->insert([
            'id' => 1,
            'phone' => 7739402691,
            'postal_code' => 60632,
            'state' => "IL",
            'city' => 'Chicago',
            'street1' => '4101',
            'street2' => ' W 42nd  Pl',
            'contact_name' => 'PAC_IL',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'country' => 'US',
            'code' => 'IL1',
            'type' => 'official',
            'gmt_offset' => 'Etc/GMT+6'
        ]);

        // 2,创建一个用户
        User::create([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'email_verify' => 1,
            'password' => Hash::make('test_user'),
        ]);

        // 3，创建一个角色
        DB::table('admin_roles')->insert([
            'id' => 1,
            'name' => '超级管理',
            'description' => '',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // 4, 创建管理员
        DB::table('admin_users')->insert([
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

        //创建 产品
        factory(Commodity::class, 10)->create([
            'user_id' => 80000,
        ]);


        // 初始化小包储位
        $this->call(WarehouseStorageSeeder::class);

        // 绑定物流渠道
        foreach ([
                     'FedEx_GRD_LARGE',
                     'DHL_PACKET_INT_PKY',
                     'DHL_PARCEL_INT_STANDARD_PLY',
                     'DHL_PARCEL_INT_DIRECT_PLT',
                     'E-PAQ-SELECT',
                     'E-PAQ-STANDARD',
                     'E-PAQ-PLUS',
                     'UPS_GRD',
                     'UPS_2_DAY_AIR',
                     'DHL_EC_EXP',
                     'DHL_EC_EXP_PLUS',
                     'DHL_EC_MAX',
                     'PAC_SS',
                     'FedEx_GRD',
                     'ZIPTO_EXP',
                     'ZIPTO_EXP_PLUS',
                     'ZIPTO_HD_LTL',
                 ] as $channelKey) {
            WarehouseShippingChannel::create([
                'channel_key' => $channelKey,
                'warehouse_id' => 1,
                'status' => WarehouseShippingChannel::STATUS_ACTIVE,
                'is_support_outbound_create' => true,
                'is_support_return_create' => true,
                'supported_outbound_types' => [
                    'outbound_order',
                    'customer_label',
                    'bill_to_third',
                    'transfer',
                ],
            ]);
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
    }
}
// @codingStandardsIgnoreEnd
