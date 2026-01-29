<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Home;

use App\InboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class WareHouseEntriesControllerTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
    }

    /**
     * @test
     * @group zpc-home-warehouse-entries
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        // 在这里构造一些warehouse_entries表的数据用来测试，数据加上后使用admin来请求对应的接口加上批量查询的参数，然后断言返回的数据是否正确
        // 1. 构造数据
        $arrData = [
            'ware1' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0001',
                'warehouse_id' => 1,
            ]),
            'ware2' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0002',
                'warehouse_id' => 1,
            ])
        ];
        $user = User::query()->where(['id' => 80000])->first();

        /**
         * 测试trackingNumber的查询
         */
        $response = $this->signIn($user)->get('/home/warehouse-entries?' . http_build_query([
            'trackingNumber' => $arrData['ware1']->trackingNumber,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        $response = $this->signIn($user)->get('/home/warehouse-entries?' . http_build_query([
            'trackingNumber' => $arrData['ware1']->trackingNumber . ',' . $arrData['ware2']->trackingNumber,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        /**
         * 测试entryId的批量查询
         */
        $response = $this->signIn($user)->get('/home/warehouse-entries?' . http_build_query([
            'entryId' => $arrData['ware1']->entryId,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        $response = $this->signIn($user)->get('/home/warehouse-entries?' . http_build_query([
            'entryId' => $arrData['ware1']->entryId . ',' . $arrData['ware2']->entryId,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
