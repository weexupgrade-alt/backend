<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Handler\MockHandler;
use App\Services\UserPanel\UserPanelService;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UserPanelServiceTest extends TestCase
{
    use WithFaker;
    use RefreshDatabase;

    public function mockUserServiceWithResponse($response = null)
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        $mock = new MockHandler($response);
        $handlerStack = HandlerStack::create($mock);
        $userService = new UserPanelService();
        $this->setPrivateValue($userService, 'client', new Client(['handler' => $handlerStack]));
        return $userService;
    }


    /**
     * 成功从用户面板获取费用名目
     * @test
     * @group Unit/Services
     */
    public function testGetChargeNames()
    {
        $chargeNames = [
            [
                'key'          => 'CHARGE_NAME_SHIPPING',
                'chinese_name' => '运费',
                'name'         => 'SHIPPING'
            ],
            [
                'key'          => 'CHARGE_NAME_SHIPPING_ADDITIONAL',
                'chinese_name' => '运费附加费',
                'name'         => 'SHIPPING_ADDITIONAL'
            ],
            [
                'key'          => 'CHARGE_NAME_SIGCON',
                'chinese_name' => '签收费',
                'name'         => 'SIGCON'
            ],
            [
                'key'          => 'CHARGE_NAME_HANDLE',
                'chinese_name' => '处理费',
                'name'         => 'HANDLE'
            ],
            [
                'key'          => 'CHARGE_NAME_PACKING',
                'chinese_name' => '包材费',
                'name'         => 'PACKING'
            ],
            [
                'key'          => 'CHARGE_NAME_SERVICE',
                'chinese_name' => '服务费',
                'name'         => 'SERVICE'
            ],
            [
                'key'          => 'CHARGE_NAME_FUEL',
                'chinese_name' => '燃油费',
                'name'         => 'FUEL'
            ],
            [
                'key'          => 'CHARGE_NAME_CHANGE_BARCODE',
                'chinese_name' => '换标费',
                'name'         => 'CHANGE_BARCODE'
            ],
            [
                'key'          => 'CHARGE_NAME_LATE_PAYMENT',
                'chinese_name' => '滞纳金',
                'name'         => 'LATE_PAYMENT'
            ],
            [
                'key'          => 'CHARGE_NAME_CATEGORY',
                'chinese_name' => '品类费',
                'name'         => 'CATEGORY'
            ],
            [
                'key'          => 'CHARGE_NAME_STORAGE',
                'chinese_name' => '仓储费',
                'name'         => 'STORAGE'
            ],
            [
                'key'          => 'CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL',
                'chinese_name' => '仓储旺季附加费',
                'name'         => 'STORAGE_BUSY_SEASON_ADDITIONAL'
            ],
            [
                'key'          => 'CHARGE_NAME_DISCARD',
                'chinese_name' => '弃置费',
                'name'         => 'DISCARD'
            ],
            [
                'key'          => 'CHARGE_NAME_TAKE_PHOTO',
                'chinese_name' => '拍照费',
                'name'         => 'TAKE_PHOTO'
            ],
            [
                'key'          => 'CHARGE_NAME_PICKUP_SELF',
                'chinese_name' => '自提费',
                'name'         => 'PICKUP_SELF'
            ],
            [
                'key'          => 'CHARGE_NAME_CHECK',
                'chinese_name' => '清点费',
                'name'         => 'CHECK'
            ],
            [
                'key'          => 'CHARGE_NAME_INBOUND_FIRST',
                'chinese_name' => '优先入库费',
                'name'         => 'INBOUND_FIRST'
            ],
            [
                'key'          => 'CHARGE_NAME_OUTBOUND_FIRST',
                'chinese_name' => '优先出库费',
                'name'         => 'OUTBOUND_FIRST'
            ],
            [
                'key'          => 'CHARGE_NAME_HANDLE_TIMEOUT',
                'chinese_name' => '延迟处理费',
                'name'         => 'HANDLE_TIMEOUT'
            ],
            [
                'key'          => 'CHARGE_NAME_UNLOADING',
                'chinese_name' => '卸柜费',
                'name'         => 'UNLOADING'
            ],
            [
                'key'          => 'CHARGE_NAME_LIVE_UNLOADING',
                'chinese_name' => '当场卸柜费',
                'name'         => 'LIVE_UNLOADING'
            ],
            [
                'key'          => 'CHARGE_NAME_UNLOADING_BOXES',
                'chinese_name' => '卸柜箱数附加费',
                'name'         => 'UNLOADING_BOXES'
            ],
            [
                'key'          => 'CHARGE_NAME_UNLOADING_SKUS',
                'chinese_name' => '卸柜SKU附加费',
                'name'         => 'UNLOADING_SKUS'
            ],
            [
                'key'          => 'CHARGE_NAME_RESIDENCE',
                'chinese_name' => '住宅地址附加费',
                'name'         => 'RESIDENCE'
            ],
            [
                'key'          => 'CHARGE_NAME_OVER_LONG',
                'chinese_name' => '超长附加费',
                'name'         => 'OVER_LONG'
            ],
            [
                'key'          => 'CHARGE_NAME_OVER_WEIGHT',
                'chinese_name' => '超重附加费',
                'name'         => 'OVER_WEIGHT'
            ],
            [
                'key'          => 'CHARGE_NAME_OVER_LARGE',
                'chinese_name' => '超大件附加费',
                'name'         => 'OVER_LARGE'
            ],
            [
                'key'          => 'CHARGE_NAME_ADDRESS_REMOTE',
                'chinese_name' => '偏远地址附加费',
                'name'         => 'ADDRESS_REMOTE'
            ],
            [
                'key'          => 'CHARGE_NAME_OVER_CHANNEL',
                'chinese_name' => '超渠道附加费',
                'name'         => 'OVER_CHANNEL'
            ],
            [
                'key'          => 'CHARGE_NAME_ABNORMITY',
                'chinese_name' => '异形附加费',
                'name'         => 'ABNORMITY'
            ],
            [
                'key'          => 'CHARGE_NAME_DANGER',
                'chinese_name' => '危险品附加费',
                'name'         => 'DANGER'
            ],
            [
                'key'          => 'CHARGE_NAME_BUSY_SEASON',
                'chinese_name' => '旺季附加费',
                'name'         => 'BUSY_SEASON'
            ],
            [
                'key'          => 'CHARGE_NAME_REFUSE_BACK',
                'chinese_name' => '拒收/召回费',
                'name'         => 'REFUSE_BACK'
            ],
            [
                'key'          => 'CHARGE_NAME_RETURN_BACK',
                'chinese_name' => '无法派送退回费',
                'name'         => 'RETURN_BACK'
            ],
            [
                'key'          => 'CHARGE_NAME_ADDRESS_CHARGE',
                'chinese_name' => '地址校验更改费',
                'name'         => 'ADDRESS_CHARGE'
            ],
            [
                'key'          => 'CHARGE_NAME_CALSUR',
                'chinese_name' => '加州地区附加费',
                'name'         => 'CALSUR'
            ],
        ];

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $chargeNames])),
        ]);
        $result = $userService->getChargeNames();

        $this->assertEquals($chargeNames, $result);
    }

    /**
     * 费用名目从中文转成英文-成功
     * @test
     * @group Unit/Services
     */
    public function testToNameSuccess()
    {
        self::testGetChargeNames();

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => null])),
        ]);
        $result = $userService->toName('地址校验更改费');

        $this->assertEquals('ADDRESS_CHARGE', $result);
    }

    /**
     * 费用名目从中文转成英文-失败
     * @test
     * @group Unit/Services
     */
    public function testToNameFail()
    {
        self::testGetChargeNames();

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => null])),
        ]);
        $result = $userService->toName('地址校验更改费哈');

        $this->assertEquals(null, $result);
    }


    public function testGetDiscount()
    {
        $mockDiscount = [ // mock 面板返回的折扣值
            'T_LRG' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_STD' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_Oversize' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
        ];
        $this->mock("user_panel", function ($mock) use ($mockDiscount) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getDiscount')->withAnyArgs()->andReturn($mockDiscount);
        });

        $user_panel = app('user_panel');
        $result = $user_panel->getDiscount(
            80000,
            1,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_BY_CARGO
        );
        $this->assertEquals($mockDiscount, $result);
    }
}
