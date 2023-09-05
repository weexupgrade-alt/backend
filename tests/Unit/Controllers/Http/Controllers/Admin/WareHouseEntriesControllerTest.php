<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin;

use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WareHouseEntriesControllerTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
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
            'ware1' => factory(WarehouseEntry::class)->create([
                'trackingNumber' => 'test_kuaidi_0001',
                'warehouse_id' => 1,
            ]),
            'ware2' => factory(WarehouseEntry::class)->create([
                'trackingNumber' => 'test_kuaidi_0002',
                'warehouse_id' => 1,
            ])
        ];

        /**
         * 根据运单号来查询
         */
        // 查询一个
        $response = $this->adminSignIn()->get('/admin/warehouse-entries?' . http_build_query([
            'trackingNumber' => $arrData['ware1']->trackingNumber,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询
        $response = $this->adminSignIn()->get('/admin/warehouse-entries?' . http_build_query([
            'trackingNumber' => $arrData['ware1']->trackingNumber . ',' . $arrData['ware2']->trackingNumber,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        /**
         * 根据ASN编码来查询
         */
        $response = $this->adminSignIn()->get('/admin/warehouse-entries?' . http_build_query([
            'entryId' => $arrData['ware1']->entryId,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询
        $response = $this->adminSignIn()->get('/admin/warehouse-entries?' . http_build_query([
            'entryId' => $arrData['ware1']->entryId . ',' . $arrData['ware2']->entryId,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
