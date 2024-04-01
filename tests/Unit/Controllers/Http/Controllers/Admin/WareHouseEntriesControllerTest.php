<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WareHouseEntriesControllerTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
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


    public function testEntryDetail()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $box1 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $box2 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $item1 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box1->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        $item2 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box2->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries/' . $entry->id . '/detail');
        $response->assertStatus(200);
        // 实到数量、不合格数量 应该是按照 item 累加起来的
        $data = $response->json()['data'];
        $this->assertEquals($data[$commodity->barCode]['real_count'], 200);
        $this->assertEquals($data[$commodity->barCode]['unqualified_count'], 400);
    }
    public function testSearchEntry()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => WarehouseEntry::TYPE_EXPRESS
        ]);
        $box = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        $entry->changeState(WarehouseEntry::STATE_SHIPPING);

        $this->adminSignIn()->get(route('admin.warehouse-entries.search', ['id' => $entry->entryId]))
        ->assertStatus(200)
        ->assertJsonFragment(['isFirstEntry' => true]);
    }
}
