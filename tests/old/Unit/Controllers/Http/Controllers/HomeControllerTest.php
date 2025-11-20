<?php

namespace Tests\old\Unit\Controllers\Http\Controllers;

use App\Models\SystemNotificationRecord;
use App\User;
use Illuminate\Support\Str;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class HomeControllerTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 200,
                'credit' => 200,
                'id' => 80000,
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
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
                ]
            ]);
        });
    }

    public function testSystemNotification()
    {
        $url = 'user.dashboard';
        $user = User::query()->find(80000);

        $response = $this->signIn($user)->get(route($url));
        $content = json_decode($response->content(), true);

        $this->assertTrue(!empty($content['data']['notifications'][0]['uuid']));
    }

    public function testGetSystemNotificationRecord()
    {
        $record = factory(SystemNotificationRecord::class)->create([
            'uuid' => 'eb2e92e2-18ba-4d11-8b56-a893af7e799c',
        ]);

        $url = 'user.dashboard';
        $user = User::query()->find(80000);

        $response = $this->signIn($user)->get(route($url));
        $content = json_decode($response->content(), true);

        $this->assertEquals($record->uuid, $content['data']['systemNotificationRecord'][0]);
    }

    public function testConfigSystemNotification()
    {
        $url = 'user.dashboard';
        $user = User::query()->find(80000);
        // 先创建一个不在时间区间内的通知
        config([
            'system_notification' => [
                [
                    'uuid' => '33ed6215-5ea4-4c5e-b9a4-2f5184a88552',
                    'title' => [
                        'cn' => '无法获取自营渠道单号通知',
                        'en' => 'Notification Regarding Unavailability of Self-operated Channel Tracking Numbers',
                    ],
                    'content' => [
                        'cn' => 'cn',
                        'en' => 'en',
                    ],
                    'start_at' => now()->addDays(5)->format('Y-m-d'),
                    'end_at' => now()->addDays(10)->format('Y-m-d'),
                ],
            ],
        ]);
        $response = $this->signIn($user)->get(route($url));
        $content = $response->json();
        $this->assertCount(0, $content['data']['notifications']);

        // 创建一个在时间区间内的通知
        config([
            'system_notification' => [
                [
                    'uuid' => '33ed6215-5ea4-4c5e-b9a4-2f5184a88552',
                    'title' => [
                        'cn' => '无法获取自营渠道单号通知',
                        'en' => 'Notification Regarding Unavailability of Self-operated Channel Tracking Numbers',
                    ],
                    'content' => [
                        'cn' => 'cn',
                        'en' => 'en',
                    ],
                    'start_at' => now()->subDays(5)->format('Y-m-d'),
                    'end_at' => now()->addDays(10)->format('Y-m-d'),
                ],
            ],
        ]);
        $response = $this->signIn($user)->get(route($url));
        $content = $response->json();
        $this->assertCount(1, $content['data']['notifications']);
        $this->assertEquals('33ed6215-5ea4-4c5e-b9a4-2f5184a88552', $content['data']['notifications'][0]['uuid']);

        // 只设置开始时间，不设置结束时间
        config([
            'system_notification' => [
                [
                    'uuid' => '33ed6215-5ea4-4c5e-b9a4-2f5184a88552',
                    'title' => [
                        'cn' => '无法获取自营渠道单号通知',
                        'en' => 'Notification Regarding Unavailability of Self-operated Channel Tracking Numbers',
                    ],
                    'content' => [
                        'cn' => 'cn',
                        'en' => 'en',
                    ],
                    'start_at' => now()->addDays(10)->format('Y-m-d'),
                ],
            ],
        ]);
        $response = $this->signIn($user)->get(route($url));
        $content = $response->json();
        $this->assertCount(0, $content['data']['notifications']);

        config([
            'system_notification' => [
                [
                    'uuid' => '33ed6215-5ea4-4c5e-b9a4-2f5184a88552',
                    'title' => [
                        'cn' => '无法获取自营渠道单号通知',
                        'en' => 'Notification Regarding Unavailability of Self-operated Channel Tracking Numbers',
                    ],
                    'content' => [
                        'cn' => 'cn',
                        'en' => 'en',
                    ],
                    'start_at' => now()->subDays(10)->format('Y-m-d'),
                ],
            ],
        ]);
        $response = $this->signIn($user)->get(route($url));
        $content = $response->json();
        $this->assertCount(1, $content['data']['notifications']);
        $this->assertEquals('33ed6215-5ea4-4c5e-b9a4-2f5184a88552', $content['data']['notifications'][0]['uuid']);
    }

    public function testSaveSystemNotificationRecord()
    {
        $url = 'home.save.system.notification.record';
        $record = factory(SystemNotificationRecord::class)->create();
        $user = User::query()->find(80000);

        $response = $this->signIn($user)->post(route($url), ['uuid' => 123123]);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('validation.uuid', $content['message']);

        $uuid = strval(Str::uuid());
        $response = $this->signIn($user)->post(route($url), ['uuid' => $uuid]);
        $content = json_decode($response->content(), true);

        $list = $content['data']['systemNotificationRecord'];
        $this->assertTrue(in_array($record->uuid, $list));
        $this->assertTrue(in_array($uuid, $list));

        // 查询一下首页，看下是否有已读的通知读取出来
        $url = 'user.dashboard';

        $response = $this->signIn($user)->get(route($url));
        $content = json_decode($response->content(), true);

        $list = $content['data']['systemNotificationRecord'];
        $this->assertTrue(in_array($record->uuid, $list));
        $this->assertTrue(in_array($uuid, $list));

        $model = SystemNotificationRecord::query()
            ->get();

        $this->assertCount(2, $model);
    }

    public function testGetOrderInfoAndReturnPlanInfo()
    {
        $url = 'user.dashboard';
        $user = User::query()->find(80000);

        $response = $this->signIn($user)->get(route($url));
        $content = json_decode($response->content(), true);
        $this->assertArrayHasKey('waitingForSortCount', $content['data']);
        $this->assertArrayHasKey('waitingForShipCount', $content['data']);
        $this->assertArrayHasKey('insufficientStockCount', $content['data']);
        $this->assertArrayHasKey('messages', $content['data']);
    }
}
// @codingStandardsIgnoreEnd
