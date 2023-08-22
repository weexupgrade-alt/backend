<?php

namespace Test\Unit\Controllers\Http\Controllers\Api\V1;

use App\Console\Commands\Ones\Currency\InitWarehouseBindChannelKeyCommand;
use App\Models\WarehouseBindChannel;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;

class ShippingChannelsControllerTest extends \Tests\TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        // 綁定仓库和渠道数据
        $bindModel = new InitWarehouseBindChannelKeyCommand();
        $bindModel->handle();

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
    }

    /**
     * @group test-shipping-charge-calculate-store
     * @return void
     */
    public function testStore()
    {
        // 请求接口拿取渠道计算之后的价格
        $params = [
            'country_code' => 'US',
            'postal_code' => '90210',
            'state' => 'CA',
            'weight' => '100',
            'width' => '1.1',
            'length' => '2.2',
            'height' => '3.3',
        ];

        // 登陆client
        $user = User::query()->first();
        $this->apiSignIn($user);

        $response = $this->postJson(route('api.v1.shipping-channels.shipping-charge-calculate'), $params);
        $content = json_decode($response->content(), true);
        $responseChannelsList = collect($content)->pluck('ename')->toArray();

        // 开始验证数据
        $warehouseId = $user->default_warehouse;
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($warehouseId);
        $warehouseCountry = $warehouse->country;

        $channels = ShippingChannel::all(
            $user->id,
            $warehouseId
        )->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true' && $channel->getAttribute('key') !== 'PAC_SS';
        });

        // 根据当前仓库拿取对应仓库绑定的渠道
        $channelKeys = [];
        if ($warehouseId) {
            $channelKeys = WarehouseBindChannel::getWarehouseBindChannelList($warehouseId);
        }

        foreach ($channels as $key => $channel) {
            $config = $channel->toArray();
            if ($warehouseId && !in_array($config['key'], $channelKeys)) {
                unset($channels[$key]);
            }
        }

        if ($params['country_code'] != $warehouseCountry) {
            // 此为国际物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        } else {
            // 此为国内物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        }

        $channelNameList = [];
        foreach ($channels as $key => $channel) {
            $config = $channel->toArray();
            $channelNameList[] = $config['name'];
        }

        $this->assertEquals(json_encode($channelNameList), json_encode($responseChannelsList));
    }
}
