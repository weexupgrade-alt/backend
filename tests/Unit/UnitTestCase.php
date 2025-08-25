<?php

namespace Tests\Unit;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class UnitTestCase extends TestCase
{
    // 方便生成fake数据
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getUsers')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs();
            // @codingStandardsIgnoreStart
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_INBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => 'CHARGE_NAME_CHECK',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
                [
                    'key' => 'CHARGE_NAME_LATE_PAYMENT',
                    'chinese_name' => 'CHARGE_NAME_LATE_PAYMENT',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_STORAGE',
                    'chinese_name' => 'CHARGE_NAME_STORAGE',
                ],
                [
                    'key' => 'CHARGE_NAME_DISCARD',
                    'chinese_name' => 'CHARGE_NAME_DISCARD',
                ],
                [
                    'key' => 'CHARGE_NAME_TAKE_PHOTO',
                    'chinese_name' => 'CHARGE_NAME_TAKE_PHOTO',
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => 'CHARGE_NAME_PICKUP_SELF',
                ],
                [
                    'key' => 'CHARGE_NAME_OUTBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_OUTBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE_TIMEOUT',
                    'chinese_name' => 'CHARGE_NAME_HANDLE_TIMEOUT',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING',
                ],
                [
                    'key' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_LIVE_UNLOADING',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_BOXES',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_SKUS',
                ],
            ]);
            // @codingStandardsIgnoreEnd
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }
}
