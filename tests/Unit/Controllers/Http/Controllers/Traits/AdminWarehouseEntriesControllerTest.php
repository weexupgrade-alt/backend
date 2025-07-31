<?php

namespace Http\Controllers\Traits;

use App\BackendTask;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class AdminWarehouseEntriesControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testSearch()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.search';
        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $url = route($baseUrl, [
           'id' => $order->entryId,
        ]);
        $response = $this->get($url);
        $response->assertStatus(422);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => '-1']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id]));
        $response->assertStatus(200);
    }
    /**
     * @test export
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testShowExport(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => '-1']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id, 'exportExcel' => 'true']));
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.index';
        $response = $this->get(route($baseUrl));
        $response->assertOk();

        $response = $this->get(route($baseUrl, [
            'exportExcel' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $response = $this->get(route($baseUrl, [
            'isOfficialShipper' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is official shipper 是无效的', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->get(route($baseUrl, [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->get(route($baseUrl, [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'test-select-2020'
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'test-select-2021'
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $entry2 = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry2->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box1->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        $item2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box2->id,
            'real_count' => 100,
            'unqualified_count' => 200,
        ]);
        // 根据 SKU 查询
        $response = $this->adminSignIn()->json(
            'GET',
            route('admin.warehouse-entries.index'),
            [
                'multiSkuOrBarCode' => $commodity->SKU,
            ]
        );
        $response->assertStatus(200);
        $response->assertSee($entry->id);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testPrint(): void
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.print';
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->get(route($baseUrl, ['id' => $warehouseEntry->id]));
        $response->assertOk();

        $response = $this->get(route($baseUrl, ['id' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['id' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

     /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShowDeleted(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entries.show';

        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $order->delete();

        $response = $this->get(route($baseUrl, ['warehouse_entry' => $order->id]));
        $response->assertStatus(200);
    }

    public function testCanPrintWarehouseEntry()
    {
        $this->adminSignIn();
        $commodityList = [
            'com1' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ]),
            'com2' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ])
        ];
        // 组织一下测试数据
        $warehouseEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id'      => 80000,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id'       => $box->id,
            'commodity_id' => $commodityList['com1']->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id'       => $box->id,
            'commodity_id' => $commodityList['com2']->id,
        ]);

        $response = $this->get(route('admin.warehouse-entries.print', ['id' => $warehouseEntry->id]));

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'warehouseEntry' => [
                        'id',
                        'entryId',
                        'entryId_dns1d',
                        'boxes' => [
                            '*' => [
                                'id',
                                'items' => [
                                    '*' => [
                                        'id',
                                        'imageUrl',
                                        'SKU',
                                        'commodity' => [
                                            'id',
                                            'SKU',
                                            'image',
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
                'meta',
                'message',
                'code'
            ]);
    }

    public function testCannotPrintNonExistentWarehouseEntry()
    {
        $this->adminSignIn();
        $response = $this->get(route('admin.warehouse-entries.print', ['id' => 9999]));

        $response
            ->assertStatus(422)
            ->assertJson(['message' => '入库单已删除，无法打印']);
    }
}
// @codingStandardsIgnoreEnd
