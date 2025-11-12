<?php

namespace Tests\Commands\Ones;

use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Tests\old\FeatureTestCase;

class UniUniAndUniUniPlusMergeTest extends FeatureTestCase
{
    protected $command;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @group UniUniAndUniUniPlusMergeTest-testHandle
     * 测试存在订单时正确更新 shipping_channel_key
     */
    public function testHandle()
    {
        $meta = '{"key":"App\\\\OutboundOrder-O8323625052800079","zone":"5","width":21,"height":17,"length":21,"weight":1070,"address":{"id":768405593290575900,"fax":null,"city":"Odenton","email":null,"phone":"8044021338","state":"MD","country":"US","street1":"646 Old Waugh Chapel Rd","street2":"","street3":"","created_at":"2025-05-28T09:37:37.000000Z","deleted_at":null,"updated_at":"2025-05-28T09:37:37.000000Z","postal_code":"21113","company_name":null,"contact_name":"BeckyNguyen","is_residence":0,"orderable_id":768405593122803700,"orderable_type":"App\\\\OutboundOrder"},"over_long":false,"warehouse":1,"attributes":{"api":"uniuni","key":"UNIUNI_PLUS","name":"UNIUNI PLUS","zone":"5","disabled":false,"api_params":[],"zone_table":"uniuni_zone","price_table":"uniuni_plus","chinese_name":"UNIUNI大包","english_name":"UNIUNI PLUS","length_limit":null,"longest_side":"0-50)","volume_limit":"<27000","weight_limit":"450-13500)","return_channel":false,"dimension_limit":null,"volume_equation":"L*W*H","domestic_channel":true,"outbound_channel":true,"busy_season_price":{"large":0,"long_weight":0},"weight_limit_unit":"g","dimension_equation":"L+W+H","enabled_parameters":["api_params","dimension_equation","dimension_limit","dimension_limit_unit","domestic_channel","label_watermark_params","length_limit","outbound_channel","price_table","price_table_weight_unit","remote_extra_price","remote_extra_table","return_channel","use_warehouse_zone","vol_weight_parameter","weight_limit","weight_limit_unit","zone_table","longest_side","volume_equation","volume_limit"],"remote_extra_price":[],"remote_extra_table":null,"use_warehouse_zone":true,"dimension_limit_unit":"cm","vol_weight_parameter":7000,"busy_season_time_slot":{"end_at":"2025-12-31","start_at":"2025-01-01"},"label_watermark_params":{"g":"sw","x":"5","y":"25"},"residential_extra_time":{"end_at":"2023-01-15","start_at":"2022-10-31"},"price_table_weight_unit":"g"},"over_weight":null,"weight_unit":"g","items_weight":702,"actual_weight":0,"volume_weight":1070,"shipping_charge":5.18,"over_long_weight":null,"items_weight_unit":"g","actual_weight_unit":"g","volume_weight_unit":"g","base_shipping_charge":5.18,"extra_shipping_charge":0,"cal_price_without_zone":false,"remote_extra_shipping_charge":0}';
        $order1 = factory(OutboundOrder::class)->create(['shipping_channel_key' => 'UNIUNI_PLUS', 'user_id' => 80000]);
        $order2 = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'UNIUNI_PLUS',
            'user_id' => 80000,
            'charged_meta' => json_decode($meta, true),
        ]);
        $order2->state = OutboundOrder::STATE_FINISHED;
        $order2->save();

        // 执行命令
        $this->artisan('one:uniuni-and-uniuni-plus-merge --save=1')->assertExitCode(Command::SUCCESS);
        $order1->refresh();
        $order2->refresh();
        $this->assertEquals('UNIUNI', $order1->shipping_channel_key);
        $this->assertEquals('UNIUNI', $order2->shipping_channel_key);
        $meta = $order2->charged_meta;
        $attributes = $meta['attributes'];
        $this->assertEquals('UNIUNI', $attributes['key']);
        $this->assertEquals('UNIUNI', $attributes['name']);
        $this->assertEquals('UNIUNI', $attributes['chinese_name']);
        $this->assertEquals('UNIUNI', $attributes['english_name']);
    }
}
